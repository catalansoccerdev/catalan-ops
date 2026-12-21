<?php
/**
 * Leaving, with "before you go" offers (designed 11 Dec 2026, built 18 Dec 2026). PHP 7.4: runs on the main site.
 *
 * The parent picks a child and a reason, sees one offer that fits the reason (from Matt's before-you-go emails),
 * and can still leave in one tap. Every request is saved in parent_requests and emailed to the office
 * (setting portal_requests_to, default inbox@) and to both parents on the account. Nothing changes in Ops
 * until staff deal with it on Ops → Parent requests.
 *
 * Cancellation policy (Matt, Dec 2026): places roll over each term. A family that misses a term's opt-out date
 * (a week before its renewal payment) is held to that term. So a child leaving now stops at the end of the last
 * term whose opt-out date has passed, and there's nothing to pay after that.
 *
 * The £30 loyalty offer is staff only (once per family, 2+ terms with us), so it is never shown here.
 */

const PA_LEAVE_REASONS = [
    'cost' => 'It costs too much',
    'time' => 'The day or time doesn’t suit',
    'break' => 'We need a break for a while',
    'enjoy' => 'They’re not enjoying it',
    'club' => 'They’ve joined a club team',
    'challenge' => 'They want more of a challenge',
    'friends' => 'Their friends have left',
    'injury' => 'Injury or illness',
    'moving' => 'We’re moving away',
    'other' => 'Something else',
];

/** What a parent can pick instead of leaving, as staff see it. */
const PA_LEAVE_CHOICES = [
    'pay3' => 'Switch to Pay in 3',
    'monthly' => 'Switch to Monthly',
    'chat' => 'A call to talk it through',
    'coach' => 'A chat with the coach',
    'pause1' => 'Pause the 1st half of term',
    'pause2' => 'Pause the 2nd half of term',
    'swap' => 'A different day',
    'moveup' => 'Move up a group',
    'friends' => 'Move to their friends’ group',
    'medical' => 'A medical pause',
];

/** Second-half-of-term restart dates (from the 26/27 calendar), by term start. */
const PA_HALF_TERMS = ['2026-09-01' => '2026-11-02', '2027-01-01' => '2027-02-22', '2027-04-01' => '2027-06-07'];

/**
 * The offer for a reason: ['title', 'text', 'options' => [[key, label, sub]], 'days' => swap days or null, 'note' => placeholder or ''].
 * Returns null for reasons with no offer (moving away), which go straight to the confirm step.
 */
function pa_leave_offer(string $reason, string $name, array $swap, string $halfTerm): ?array
{
    $o = ['title' => '', 'text' => '', 'options' => [], 'days' => null, 'note' => ''];
    switch ($reason) {
        case 'cost':
            $o['title'] = 'Spread the cost';
            $o['text'] = 'Same classes, same coaches, smaller payments.';
            $o['options'] = [
                ['pay3', 'Pay in 3', '3 Direct Debits: at renewal, then the end of the next 2 months'],
                ['monthly', 'Monthly', '4 card payments, on the day of the month that suits you'],
                ['chat', 'Talk it through with us', 'We’ll give you a call'],
            ];
            break;
        case 'time':
        case 'club':
            $o['title'] = $reason === 'club' ? 'Keep both' : 'Try another day';
            $o['text'] = $reason === 'club'
                ? 'Catalan builds the skills that show on match day, and midweek classes keep weekends free for matches.'
                : $name . '’s place and payments move across with them.';
            $o['days'] = isset($swap['days']) ? $swap['days'] : [];
            $o['note'] = 'e.g. after 5pm';
            break;
        case 'break':
            $o['title'] = 'Take half a term off';
            $o['text'] = 'Keep ' . $name . '’s place and your member perks, as long as they’re booked in for the other half.';
            $o['options'] = [
                ['pause1', 'Pause the 1st half', $halfTerm !== '' ? 'Back from ' . $halfTerm : 'Back after half term'],
                ['pause2', 'Pause the 2nd half', 'Play until half term'],
            ];
            break;
        case 'enjoy':
            $o['title'] = 'Let’s talk first';
            $o['text'] = 'We want every child to love their football. Tell us what’s up and we’ll sort it with ' . $name . '’s coach.';
            $o['options'] = [['coach', 'Ask for a chat with the coach', 'We’ll give you a call']];
            $o['note'] = 'What’s not working? (optional)';
            break;
        case 'challenge':
            $o['title'] = 'Move up a group';
            $o['text'] = 'We’ll look at an older or stronger group for ' . $name . ', as long as there’s a space.';
            $o['options'] = [['moveup', 'Ask to move up', 'We’ll offer a class']];
            break;
        case 'friends':
            $o['title'] = 'Join their friends';
            $o['text'] = 'We can move ' . $name . ' to their friends’ group, or help a friend join them.';
            $o['options'] = [['friends', 'Move to my friends’ group', 'Tell us their names above']];
            $o['note'] = 'Friends’ names (optional)';
            break;
        case 'injury':
            $o['title'] = 'Take the time you need';
            $o['text'] = 'Ask about a medical pause that keeps ' . $name . '’s place.';
            $o['options'] = [['medical', 'Ask about a medical pause', 'We’ll give you a call']];
            break;
        case 'other':
            $o['title'] = 'Tell us more';
            $o['text'] = 'There might be something we can do.';
            $o['options'] = [['chat', 'Talk it through with us', 'We’ll give you a call']];
            $o['note'] = 'What’s happened? (optional)';
            break;
        default:
            return null;
    }
    return $o;
}

/** "2027-03-20" → "Sat 20 Mar". */
function pa_leave_date(string $ymd): string
{
    $t = strtotime($ymd);
    return $t ? date('D j M', $t) : '';
}

/**
 * When a child who leaves today would stop, under the cancellation policy.
 * $mine is the child's classes from pa_classes() (this term and next). Returns:
 *   term, term_start  the last term they're held to ("Jan–Mar 2027")
 *   held             true when that's next term, because its opt-out date has passed
 *   optout           that opt-out date (Y-m-d) when held
 *   has_class        whether they have a class in that term
 *   last_class       the class's last date in that term (Y-m-d), or ''
 *   last_label       "Last class: Sat 20 Mar", or "Classes until 22 Mar" when the end date isn't a class day
 *   after            the first term they won't pay for ("Apr–Jul 2027"), after_by its opt-out date or ''
 *   pause_term       the term a half-term pause would be in, half_term its second-half restart ("Mon 22 Feb") or ''
 */
function pa_leave_plan(array $mine, string $today): array
{
    $cur = pills_term($today);
    $next = pills_next_term($cur[0]);
    $dates = pills_dates(pa_db());
    $optout = function (string $start) use ($dates): string {
        $r = isset($dates[$start]['renewal']) ? (string) $dates[$start]['renewal'] : '';
        return $r !== '' ? date('Y-m-d', strtotime($r . ' -7 days')) : '';
    };
    $now = [];
    $nxt = [];
    foreach ($mine as $c) {
        if ($c['when'] === 'next') {
            $nxt[] = $c;
        } else {
            $now[] = $c;
        }
    }
    $o = $optout($next[0]);
    $held = $nxt && $o !== '' && $today > $o;
    $term = $held ? $next : $cur;
    $inTerm = $held ? $nxt : $now;
    $after = pills_next_term($term[0]);
    $last = '';
    $label = '';
    if ($inTerm) {
        $ids = array_map(function ($c) { return (int) $c['id']; }, $inTerm);
        $row = pa_one('SELECT MAX(ends_on) AS e FROM programmes WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
        $last = $row && $row['e'] ? (string) $row['e'] : '';
        if ($last !== '') {
            $days = array_map(function ($c) { return strtolower(substr((string) $c['day'], 0, 3)); }, $inTerm);
            $label = in_array(strtolower(date('D', strtotime($last))), $days, true)
                ? 'Last class: ' . pa_leave_date($last)
                : 'Classes until ' . date('j M', strtotime($last));
        }
    }
    // A half-term pause is in the term they're committed to, unless its second half has nearly started
    $pause = $term;
    $ht = array_key_exists($pause[0], PA_HALF_TERMS) ? PA_HALF_TERMS[$pause[0]] : '';
    if ($ht !== '' && $today > date('Y-m-d', strtotime($ht . ' -7 days'))) {
        $pause = pills_next_term($pause[0]);
        $ht = array_key_exists($pause[0], PA_HALF_TERMS) ? PA_HALF_TERMS[$pause[0]] : '';
    }
    return [
        'term' => $term[2], 'term_start' => $term[0], 'held' => $held, 'optout' => $held ? $o : '',
        'has_class' => (bool) $inTerm, 'last_class' => $last, 'last_label' => $label,
        'after' => $after[2], 'after_by' => $optout($after[0]), 'today' => $today,
        'pause_term' => $pause[2], 'half_term' => $ht !== '' ? pa_leave_date($ht) : '',
    ];
}

/** The "What happens" lines for the confirm step and the emails: [icon, bold line, small line]. */
function pa_leave_steps(array $plan, string $name): array
{
    $t = pa_short_term($plan['term']);
    $s = [];
    if ($plan['has_class']) {
        $s[] = ['calendar', $plan['last_label'] !== '' ? $plan['last_label'] : 'Classes carry on to the end of term', $name . '’s classes carry on to the end of the ' . $t . ' term'];
        $s[] = ['card', $t . ' payments go ahead as booked', $plan['held'] && $plan['optout'] !== ''
            ? 'The opt-out date for ' . $t . ' was ' . pa_leave_date($plan['optout'])
            : 'The ' . $t . ' term is already booked'];
    } else {
        $s[] = ['calendar', 'We’ll confirm the details', 'We couldn’t find a class for ' . $name . ' in ' . $t];
    }
    $a = pa_short_term($plan['after']);
    // Only say they're in time when they are (a child with no class next term may be past its opt-out date already)
    $s[] = ['check', 'Nothing to pay for the ' . $a . ' term', $plan['after_by'] !== '' && $plan['today'] <= $plan['after_by']
        ? 'You’re telling us before the ' . pa_leave_date($plan['after_by']) . ' opt-out date'
        : ''];
    return $s;
}

/** The parent_requests table (also made by Ops on first use). False if it can't be made, so callers still email. */
function pa_leave_table(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    try {
        pa_db()->exec("CREATE TABLE IF NOT EXISTS parent_requests (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            family_id INT UNSIGNED NOT NULL,
            child_id INT UNSIGNED NULL,
            kind VARCHAR(10) NOT NULL,
            reason VARCHAR(20) NOT NULL DEFAULT '',
            choice VARCHAR(20) NOT NULL DEFAULT '',
            days VARCHAR(120) NOT NULL DEFAULT '',
            note VARCHAR(500) NOT NULL DEFAULT '',
            class_text VARCHAR(255) NOT NULL DEFAULT '',
            told TEXT NULL,
            last_term VARCHAR(40) NOT NULL DEFAULT '',
            last_class DATE NULL,
            sent_to VARCHAR(255) NOT NULL DEFAULT '',
            status VARCHAR(10) NOT NULL DEFAULT 'new',
            outcome VARCHAR(20) NOT NULL DEFAULT '',
            staff_note VARCHAR(500) NOT NULL DEFAULT '',
            handled_by INT UNSIGNED NULL,
            handled_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_preq_status (status, created_at),
            KEY idx_preq_family (family_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $ok = true;
    } catch (Throwable $ex) {
        error_log('parent account: parent_requests table: ' . $ex->getMessage());
        $ok = false;
    }
    return $ok;
}

/** Saves a request; returns its id, or 0 if it couldn't be saved (the emails still go). */
function pa_leave_save(array $row): int
{
    if (!pa_leave_table()) {
        return 0;
    }
    $cols = ['family_id', 'child_id', 'kind', 'reason', 'choice', 'days', 'note', 'class_text', 'told', 'last_term', 'last_class', 'sent_to'];
    $vals = [];
    foreach ($cols as $c) {
        $vals[] = array_key_exists($c, $row) ? $row[$c] : ($c === 'child_id' || $c === 'last_class' || $c === 'told' ? null : '');
    }
    try {
        pa_db()->prepare('INSERT INTO parent_requests (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')->execute($vals);
        return (int) pa_db()->lastInsertId();
    } catch (Throwable $ex) {
        error_log('parent account: saving a parent request: ' . $ex->getMessage());
        return 0;
    }
}

/** A note on the family in Ops, as the 25 Nov plan says ("each request also adds a note on the family"). Best effort. */
function pa_leave_family_note(int $fid, string $body): void
{
    try {
        pa_db()->prepare("INSERT INTO notes (related_type, related_id, body, author_name) VALUES ('family', ?, ?, 'Parent account')")->execute([$fid, $body]);
    } catch (Throwable $ex) {
        error_log('parent account: family note: ' . $ex->getMessage());
    }
}

/** A short note from the form: one line, at most $max characters. */
function pa_leave_note(string $key, int $max = 500): string
{
    $note = trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', (string) ($_POST[$key] ?? '')));
    return function_exists('mb_substr') ? mb_substr($note, 0, $max) : substr($note, 0, $max);
}

/** Both parents' email addresses on the account, valid and different. */
function pa_leave_parent_emails(array $f): array
{
    $out = [];
    foreach ([(string) $f['email'], (string) $f['email2']] as $e) {
        $e = strtolower(trim($e));
        if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL) && !in_array($e, $out, true)) {
            $out[] = $e;
        }
    }
    return $out;
}

/** The child's classes as text lines, for emails and the saved request. */
function pa_leave_class_text(array $mine): string
{
    $lines = [];
    foreach (pa_class_lines($mine) as $c) {
        $lines[] = trim($c['day'] . ' ' . $c['time']) . ($c['group'] !== '' ? ' (' . $c['group'] . ')' : '') . ' – ' . implode(', ', $c['terms']) . ($c['leaving'] ? ' – not renewing' : '');
    }
    return implode('; ', $lines);
}

/** The request emails: one to the office (reply goes to the parent), one to both parents. Returns true if the office email went. */
function pa_leave_mail(array $f, array $k, string $kind, string $reason, string $choiceLabel, array $days, string $note, string $classText, array $steps, int $reqId): bool
{
    $fid = (int) $f['id'];
    $child = trim($k['first_name'] . ' ' . (string) $k['last_name']);
    $first = (string) $k['first_name'];
    $why = array_key_exists($reason, PA_LEAVE_REASONS) ? PA_LEAVE_REASONS[$reason] : '';
    $told = [];
    foreach ($steps as $s) {
        $told[] = '  - ' . $s[1] . ($s[2] !== '' ? ' (' . $s[2] . ')' : '');
    }
    $emails = pa_leave_parent_emails($f);
    $head = $kind === 'leave' ? 'Leaving request from the parent account' : 'Before you go: they chose an offer instead of leaving';
    $body = $head . "\n\n"
        . 'Child: ' . $child . "\n"
        . 'Family: ' . $f['name'] . ' (Ops: https://ops.catalansoccer.com/families/' . $fid . ")\n"
        . 'Email: ' . implode(', ', $emails) . "\n"
        . ($f['phone'] ? 'Phone: ' . $f['phone'] . "\n" : '')
        . "\nClass: " . ($classText !== '' ? $classText : '(none)') . "\n"
        . 'Reason: ' . ($why !== '' ? $why : '(none given)') . "\n"
        . ($kind === 'leave' ? "They chose: still leaving\n" : 'They chose: ' . $choiceLabel . "\n")
        . ($days ? 'Days that suit: ' . implode(', ', $days) . "\n" : '')
        . ($note !== '' ? 'Note: ' . $note . "\n" : '')
        . ($told ? "\nWhat the parent was told:\n" . implode("\n", $told) . "\n" : '')
        . "\nNothing has changed in Ops. "
        . ($reqId > 0 ? 'Deal with it on Ops → Parent requests: https://ops.catalansoccer.com/parent-requests/' . $reqId . "\n" : "It couldn't be saved in Ops, so please deal with it from this email.\n");
    $subject = $kind === 'leave' ? 'Leaving request: ' . $child . ' (' . $f['name'] . ')' : 'Before you go: ' . $child . ' (' . $f['name'] . ') – ' . $choiceLabel;
    $ok = pa_mail(pa_setting('portal_requests_to', PA_EMAIL), $subject, $body, $emails ? $emails[0] : '');

    // Both parents hear about it, so nobody is caught out
    if ($kind === 'leave') {
        $ps = 'We’ve got your leaving request for ' . $first;
        $pb = "Hi,\n\nThanks for letting us know that " . $first . " is thinking of leaving Catalan Soccer. Here’s what you told us:\n\n"
            . 'Reason: ' . ($why !== '' ? $why : 'not given') . "\n" . ($note !== '' ? 'Your note: ' . $note . "\n" : '')
            . ($told ? "\nWhat happens:\n" . implode("\n", $told) . "\n" : '')
            . "\nWe’ll confirm " . $first . "’s last class by email within 2 working days. Nothing changes until we do.\n\n"
            . "Changed your mind? Just reply to this email and we’ll keep " . $first . "’s place.\n\n"
            . "Best wishes,\nThe Catalan Soccer Team\n07378 342588\n";
    } else {
        $ps = 'Thanks, we’ll be in touch about ' . $first;
        $pb = "Hi,\n\nThanks for letting us know what’s going on with " . $first . ". You asked for: " . $choiceLabel
            . ($days ? ' (' . implode(', ', $days) . ')' : '') . ".\n\n"
            . "We’ll be in touch within 2 working days to sort it. Nothing changes until you say yes.\n\n"
            . "Best wishes,\nThe Catalan Soccer Team\n07378 342588\n";
    }
    foreach ($emails as $e) {
        pa_mail($e, $ps, $pb);
    }
    return $ok;
}

/* ---------- pages ---------- */

/** GET /leave : which child, and why. */
function pa_page_leave(string $error = ''): void
{
    $family = pa_require_family();
    $kids = [];
    foreach (pa_kids((int) $family['id']) as $k) {
        $kids[] = ['id' => (int) $k['id'], 'name' => (string) $k['first_name']];
    }
    if (!$kids) {
        pa_render('message', ['title' => 'Leaving', 'tab' => 'swaps', 'heading' => 'No children on your account', 'text' => 'Please call or WhatsApp us.', 'back' => '/swaps']);
        return;
    }
    $pick = (int) ($_GET['child'] ?? 0);
    if (!in_array($pick, array_column($kids, 'id'), true)) {
        $pick = $kids[0]['id'];
    }
    pa_render('leave', ['title' => 'Leaving', 'tab' => 'swaps', 'kids' => $kids, 'pick' => $pick, 'error' => $error]);
}

/** POST /leave : a reason picked, so show its offer (or go straight to the last step). */
function pa_post_leave(): void
{
    $family = pa_require_family();
    pa_check_csrf();
    $k = pa_family_child($family, (int) ($_POST['child'] ?? 0));
    $reason = (string) ($_POST['reason'] ?? '');
    if (!array_key_exists($reason, PA_LEAVE_REASONS)) {
        pa_redirect('/leave?child=' . (int) $k['id']);
    }
    $offer = pa_leave_offer($reason, (string) $k['first_name'], ['days' => []], '');
    pa_redirect('/leave/' . (int) $k['id'] . ($offer === null ? '/confirm' : '') . '?reason=' . $reason);
}

/** The child's classes and leave plan, used by the offer, confirm and send steps. */
function pa_leave_context(array $family, int $childId): array
{
    $k = pa_family_child($family, $childId);
    $classes = pa_classes((int) $family['id'], date('Y-m-d'));
    $mine = isset($classes[$childId]) ? $classes[$childId] : [];
    $plan = pa_leave_plan($mine, date('Y-m-d'));
    return [$k, $mine, $plan];
}

/** GET /leave/{child}?reason=… : one offer that fits the reason. */
function pa_page_leave_offer(int $childId, string $error = ''): void
{
    $family = pa_require_family();
    list($k, $mine, $plan) = pa_leave_context($family, $childId);
    $reason = (string) ($_GET['reason'] ?? $_POST['reason'] ?? '');
    if (!array_key_exists($reason, PA_LEAVE_REASONS)) {
        pa_redirect('/leave?child=' . $childId);
    }
    $swap = pa_swap_days($mine);
    $offer = pa_leave_offer($reason, (string) $k['first_name'], $swap, $plan['half_term']);
    if ($offer === null) {
        pa_redirect('/leave/' . $childId . '/confirm?reason=' . $reason);
    }
    pa_render('leave_offer', ['title' => 'Before you go', 'tab' => 'swaps', 'kid' => $k, 'reason' => $reason, 'offer' => $offer,
        'termShort' => $swap['term'] !== '' ? pa_short_term($swap['term']) : '', 'error' => $error]);
}

/** POST /leave/{child}/stay : they took the offer. Saved and emailed; staff sort it. */
function pa_post_leave_stay(int $childId): void
{
    $family = pa_require_family();
    pa_check_csrf();
    list($k, $mine, $plan) = pa_leave_context($family, $childId);
    $reason = (string) ($_POST['reason'] ?? '');
    $swap = pa_swap_days($mine);
    $offer = array_key_exists($reason, PA_LEAVE_REASONS) ? pa_leave_offer($reason, (string) $k['first_name'], $swap, $plan['half_term']) : null;
    $choice = (string) ($_POST['option'] ?? '');
    $allowed = $offer === null ? [] : ($offer['days'] !== null ? ['swap'] : array_column($offer['options'], 0));
    if (!in_array($choice, $allowed, true)) {
        pa_redirect('/leave?child=' . $childId);
    }
    $days = [];
    if ($choice === 'swap') {
        foreach ((array) ($_POST['days'] ?? []) as $d) {
            if (is_string($d) && in_array($d, $offer['days'], true) && !in_array($d, $days, true)) {
                $days[] = $d;
            }
        }
    }
    $note = pa_leave_note('note', 300);
    if ($choice === 'swap' && !$days && $note === '') {
        $_GET['reason'] = $reason;
        pa_page_leave_offer($childId, 'Pick a day, or tell us what would suit.');
        return;
    }
    pa_leave_send($family, $k, $mine, $plan, 'offer', $reason, $choice, $days, $note, []);
    $label = PA_LEAVE_CHOICES[$choice];
    pa_render('message', ['title' => 'Thanks', 'tab' => 'swaps', 'heading' => 'Thanks, we’ll be in touch',
        'text' => 'You asked for: ' . $label . '. We’ll call or email within 2 working days to sort it. Nothing changes until you say yes.', 'back' => '/swaps']);
}

/** GET /leave/{child}/confirm?reason=… : what happens and when, then send. */
function pa_page_leave_confirm(int $childId): void
{
    $family = pa_require_family();
    list($k, $mine, $plan) = pa_leave_context($family, $childId);
    $reason = (string) ($_GET['reason'] ?? '');
    if (!array_key_exists($reason, PA_LEAVE_REASONS)) {
        $reason = 'other';
    }
    $offer = pa_leave_offer($reason, (string) $k['first_name'], ['days' => []], '');
    pa_render('leave_confirm', ['title' => 'Leaving', 'tab' => 'swaps', 'kid' => $k, 'reason' => $reason, 'classes' => $mine,
        'steps' => pa_leave_steps($plan, (string) $k['first_name']),
        'back' => $offer === null ? '/account/leave?child=' . $childId : '/account/leave/' . $childId . '?reason=' . $reason]);
}

/** POST /leave/{child} : still leaving. Saved and emailed to the office and both parents. */
function pa_post_leave_send(int $childId): void
{
    $family = pa_require_family();
    pa_check_csrf();
    list($k, $mine, $plan) = pa_leave_context($family, $childId);
    $reason = (string) ($_POST['reason'] ?? '');
    if (!array_key_exists($reason, PA_LEAVE_REASONS)) {
        $reason = 'other';
    }
    $steps = pa_leave_steps($plan, (string) $k['first_name']);
    pa_leave_send($family, $k, $mine, $plan, 'leave', $reason, '', [], pa_leave_note('note'), $steps);
    pa_redirect('/leave/sent/' . $childId);
}

/** Saves and emails a request. Shows a message instead if the family has sent a lot today or the office email failed. */
function pa_leave_send(array $family, array $k, array $mine, array $plan, string $kind, string $reason, string $choice, array $days, string $note, array $steps): void
{
    $fid = (int) $family['id'];
    $recent = (int) pa_val("SELECT COUNT(*) FROM dt_attempts WHERE kind = 'leave' AND family_id = ? AND ok = 1 AND created_at > NOW() - INTERVAL 1 DAY", [$fid]);
    if ($recent >= 5) {
        pa_render('message', ['title' => 'Already sent', 'tab' => 'swaps', 'heading' => 'We’ve got your requests', 'text' => 'We’ll be in touch soon. If it’s urgent, call or WhatsApp us.', 'back' => '/swaps']);
        exit;
    }
    $f = pa_one('SELECT id, name, email, email2, phone FROM families WHERE id = ?', [$fid]);
    $classText = pa_leave_class_text($mine);
    $told = [];
    foreach ($steps as $s) {
        $told[] = $s[1] . ($s[2] !== '' ? ' (' . $s[2] . ')' : '');
    }
    $id = pa_leave_save([
        'family_id' => $fid, 'child_id' => (int) $k['id'], 'kind' => $kind, 'reason' => $reason, 'choice' => $choice,
        'days' => implode(', ', $days), 'note' => $note, 'class_text' => substr($classText, 0, 255),
        'told' => $told ? implode("\n", $told) : null,
        'last_term' => $kind === 'leave' ? $plan['term'] : '', 'last_class' => $kind === 'leave' && $plan['last_class'] !== '' ? $plan['last_class'] : null,
        'sent_to' => implode(', ', pa_leave_parent_emails($f)),
    ]);
    $label = $choice !== '' && array_key_exists($choice, PA_LEAVE_CHOICES) ? PA_LEAVE_CHOICES[$choice] : '';
    $why = array_key_exists($reason, PA_LEAVE_REASONS) ? PA_LEAVE_REASONS[$reason] : '';
    pa_leave_family_note($fid, ($kind === 'leave' ? 'Leaving request for ' . $k['first_name'] . ' from the parent account: ' . $why . '.'
            : 'Before you go (parent account): ' . $k['first_name'] . ' – ' . $why . '. Asked for: ' . $label . ($days ? ' (' . implode(', ', $days) . ')' : '') . '.')
        . ($note !== '' ? ' Note: "' . $note . '".' : '') . ($id > 0 ? ' See Parent requests #' . $id . '.' : '') . ' Nothing changed yet.');
    $ok = pa_leave_mail($f, $k, $kind, $reason, $label, $days, $note, $classText, $steps, $id);
    pa_attempt('leave', $fid, $ok || $id > 0);
    if (!$ok && $id === 0) {
        pa_render('message', ['title' => 'Not sent', 'tab' => 'swaps', 'heading' => 'Sorry, that didn’t send', 'text' => 'Please call or WhatsApp us on 07378 342588.', 'back' => '/swaps']);
        exit;
    }
}

/** GET /leave/sent/{child} */
function pa_page_leave_sent(int $childId): void
{
    $family = pa_require_family();
    $k = pa_family_child($family, $childId);
    pa_render('leave_done', ['title' => 'Request sent', 'tab' => 'swaps', 'name' => (string) $k['first_name']]);
}
