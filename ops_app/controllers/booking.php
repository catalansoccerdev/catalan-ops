<?php
declare(strict_types=1);

/*
 * Online class booking (public pages at /book).
 * The parent enters their details and their children's, picks a class for each child, and a £10 per child
 * booking fee is HELD on their card with Stripe Checkout (manual capture). Staff confirm (charge) or cancel
 * (release) it on /bookings. See controllers/bookingops.php for the Ops side.
 */

const BOOK_DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

/* ---------- Settings ---------- */

function bk_get(string $k, string $default = ''): string
{
    $v = Db::value('SELECT v FROM settings WHERE k = ?', [$k]);
    return $v === null || $v === '' ? $default : (string) $v;
}

function bk_set(string $k, ?string $v): void
{
    Db::run('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v ?? '']);
}

function bk_fee(): float
{
    return max(0.5, (float) bk_get('booking_fee', '10'));
}

function bk_max(): int
{
    return max(1, (int) bk_get('booking_max', '14'));
}

/** Age groups from the settings: [['label' => 'Ninos', 'min' => 4, 'max' => 5, 'codes' => ['MINI']], ...] */
function bk_groups(): array
{
    $out = [];
    foreach (preg_split('/\R/', bk_get('booking_groups', "Ninos | 4-5 | MINI\nSuper Ninos | 6-8 | SUPER\nMaestros | 9-16 | MAESTRO")) as $line) {
        $p = array_map('trim', explode('|', $line));
        if (count($p) < 3 || $p[0] === '' || !preg_match('/^(\d+)\s*[-–]\s*(\d+)$/', $p[1], $m)) {
            continue;
        }
        $codes = array_values(array_filter(array_map(fn($c) => strtoupper(trim($c)), explode(',', $p[2]))));
        $out[] = ['label' => $p[0], 'min' => (int) $m[1], 'max' => (int) $m[2], 'codes' => $codes];
    }
    return $out;
}

/** School-year age: how old the child was on 31 August at the start of this school year. */
function bk_school_age(string $dob, ?string $on = null): int
{
    $t = new DateTime($on ?? 'today');
    $y = (int) $t->format('Y') - ((int) $t->format('n') >= 9 ? 0 : 1);
    return (new DateTime($dob))->diff(new DateTime("$y-08-31"))->y;
}

function bk_group_for(string $dob): ?array
{
    $age = bk_school_age($dob);
    foreach (bk_groups() as $g) {
        if ($age >= $g['min'] && $age <= $g['max']) {
            return $g;
        }
    }
    return null;
}

/** A class can be offered/suggested for a child only if the children already in it are about the same age. (26 Oct 2026) */
const CLASS_AGE_MAX_GAP = 1.5; // 18 months

/** Exact age in years (e.g. 4.3). */
function bk_age_exact(string $dob): float
{
    return max(0, (time() - strtotime($dob)) / (365.25 * 86400));
}

/** Average age of the children in each live/pending class: [programme_id => years], cached per request. */
function bk_class_avg_ages(): array
{
    static $avg = null;
    if ($avg === null) {
        $avg = [];
        foreach (Db::all("SELECT e.programme_id AS pid, ROUND(AVG(TIMESTAMPDIFF(MONTH, c.date_of_birth, CURDATE())) / 12, 1) AS a
                          FROM enrolments e JOIN children c ON c.id = e.child_id JOIN programmes p ON p.id = e.programme_id
                          WHERE e.status = 'active' AND c.date_of_birth IS NOT NULL AND p.status IN ('live', 'pending') GROUP BY e.programme_id") as $r) {
            $avg[(int) $r['pid']] = (float) $r['a'];
        }
    }
    return $avg;
}

/** Is a class's average age close enough to the child's? Classes with no ages known count as a fit. */
function class_age_fits(?float $avg, float $age): bool
{
    return $avg === null || abs($avg - $age) <= CLASS_AGE_MAX_GAP;
}

/** Does a class name carry one of the group's codes (e.g. "SUPER/MINI" matches SUPER and MINI)? */
function bk_class_in_group(array $c, array $g): bool
{
    $name = strtoupper((string) $c['name']);
    foreach ($g['codes'] as $code) {
        if ($code !== '' && preg_match('/(?<![A-Z])' . preg_quote($code, '/') . '/', $name)) {
            return true;
        }
    }
    return false;
}

/** Parent-facing age label for a class: the override, else the groups whose codes it carries. */
function bk_class_label(array $c): string
{
    if (!empty($c['age_label'])) {
        return (string) $c['age_label'];
    }
    $l = [];
    foreach (bk_groups() as $g) {
        if (bk_class_in_group($c, $g)) {
            $l[] = $g['label'] . ' (' . $g['min'] . ($g['max'] >= 16 ? '+' : '–' . $g['max']) . ')';
        }
    }
    return implode(' / ', $l);
}

function bk_day(array $c): string
{
    $day = strtolower(trim((string) $c['day_of_week']));
    if (in_array($day, BOOK_DAYS, true)) {
        return $day;
    }
    foreach (BOOK_DAYS as $d) {
        if (stripos((string) $c['name'], $d) !== false) {
            return $d;
        }
    }
    return '';
}

/** The class's next session dates (from tomorrow, or the term start), up to $n of them. */
function bk_dates(array $c, int $n = 4, ?string $from = null): array
{
    $day = bk_day($c);
    if ($day === '' || empty($c['ends_on'])) {
        return [];
    }
    $d = new DateTime(max($from ?? date('Y-m-d', strtotime('+1 day')), (string) ($c['starts_on'] ?: date('Y-m-d'))));
    while (strtolower($d->format('l')) !== $day) {
        $d->modify('+1 day');
    }
    $out = [];
    while ($d->format('Y-m-d') <= $c['ends_on'] && count($out) < $n) {
        if (!function_exists('class_closed') || !class_closed($d->format('Y-m-d'))) { // skip camp weeks / closed days
            $out[] = $d->format('Y-m-d');
        }
        $d->modify('+7 days');
    }
    return $out;
}

/** Places taken in a class: children in it, plus held bookings and parents paying right now. */
function bk_taken(int $programmeId, int $exceptBooking = 0): int
{
    $enrolled = (int) Db::value("SELECT COUNT(*) FROM enrolments WHERE programme_id = ? AND status = 'active'", [$programmeId]);
    $pending = (int) Db::value(
        "SELECT COUNT(*) FROM online_booking_children k JOIN online_bookings b ON b.id = k.booking_id
          WHERE k.programme_id = ? AND k.removed = 0 AND k.enrolment_id IS NULL AND b.id <> ?
            AND (b.status = 'held' OR (b.status = 'checkout' AND b.updated_at > NOW() - INTERVAL 35 MINUTE))",
        [$programmeId, $exceptBooking]
    );
    return $enrolled + $pending;
}

function bk_capacity(array $c): int
{
    return min(bk_max(), $c['capacity'] ? (int) $c['capacity'] : bk_max());
}

/** Classes open for online booking, with day, time, label and spaces. */
function bk_classes(int $exceptBooking = 0): array
{
    $rows = Db::all(
        "SELECT * FROM programmes WHERE archived = 0 AND type = 'class' AND online_booking = 1 AND status IN ('live','pending')
            AND (ends_on IS NULL OR ends_on >= CURDATE())"
    );
    $out = [];
    foreach ($rows as $c) {
        $c['day'] = bk_day($c);
        $c['dates'] = bk_dates($c);
        if ($c['day'] === '' || !$c['dates']) {
            continue;
        }
        $c['min'] = function_exists('sib_minutes') ? sib_minutes((string) $c['name']) : null;
        $c['time'] = function_exists('sib_time_label') ? sib_time_label($c['min']) : '';
        $c['label'] = bk_class_label($c);
        $c['spaces'] = max(0, bk_capacity($c) - bk_taken((int) $c['id'], $exceptBooking));
        $out[(int) $c['id']] = $c;
    }
    uasort($out, fn($a, $b) => [array_search($a['day'], BOOK_DAYS, true), $a['min'] ?? 9999] <=> [array_search($b['day'], BOOK_DAYS, true), $b['min'] ?? 9999]);
    return $out;
}

function bk_class_title(array $c): string
{
    $t = ucfirst((string) ($c['day'] ?? bk_day($c)));
    $time = $c['time'] ?? (function_exists('sib_minutes') ? sib_time_label(sib_minutes((string) $c['name'])) : '');
    return trim($t . ' ' . $time) . (($c['label'] ?? '') !== '' ? ' · ' . $c['label'] : '');
}

/* ---------- Stripe ---------- */

function stripe_api(string $method, string $path, array $params = []): array
{
    if (ops_is_test()) {
        throw new RuntimeException('Card payments are switched off on the test copy.');
    }
    $key = bk_get('stripe_secret');
    if ($key === '') {
        throw new RuntimeException('Stripe is not set up yet (Admin → Online booking).');
    }
    $ch = curl_init('https://api.stripe.com/v1/' . ltrim($path, '/') . ($method === 'GET' && $params ? '?' . http_build_query($params) : ''));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_USERPWD => $key . ':',
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['Stripe-Version: 2024-06-20'],
    ]);
    if ($method !== 'GET') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    }
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        throw new RuntimeException('Could not reach Stripe: ' . $err);
    }
    $j = json_decode((string) $body, true) ?: [];
    if ($code >= 400) {
        throw new RuntimeException('Stripe: ' . ($j['error']['message'] ?? "error $code"));
    }
    return $j;
}

function bk_base_url(): string
{
    return 'https://' . ($_SERVER['HTTP_HOST'] ?? 'ops.catalansoccer.com');
}

/** A fresh Stripe Checkout page for the booking (£fee per child, card held not charged). */
function bk_checkout(array $b, int $minutes = 31): string
{
    $n = (int) Db::value('SELECT COUNT(*) FROM online_booking_children WHERE booking_id = ? AND removed = 0', [$b['id']]);
    $fee = (float) $b['fee'];
    $s = stripe_api('POST', 'checkout/sessions', [
        'mode' => 'payment',
        'customer_email' => $b['email'],
        'client_reference_id' => $b['ref'],
        'line_items' => [[
            'quantity' => max(1, $n),
            'price_data' => ['currency' => 'gbp', 'unit_amount' => (int) round($fee * 100),
                'product_data' => ['name' => 'Catalan Soccer class booking fee', 'description' => 'Held on your card until we confirm your place. Comes off the term fee.']],
        ]],
        'payment_intent_data' => ['capture_method' => 'manual', 'description' => 'Class booking ' . $b['ref'], 'metadata' => ['booking' => $b['ref']]],
        'metadata' => ['booking' => $b['ref']],
        'expires_at' => time() + $minutes * 60,
        'success_url' => bk_base_url() . '/book/done?ref=' . $b['ref'],
        'cancel_url' => bk_base_url() . '/book/pay?ref=' . $b['ref'],
    ]);
    Db::run("UPDATE online_bookings SET stripe_session = ?, checkout_url = ?, checkout_until = ?, status = IF(status IN ('details','checkout','expired','abandoned'), 'checkout', status), updated_at = NOW() WHERE id = ?",
        [$s['id'], $s['url'], date('Y-m-d H:i:s', time() + ($minutes - 1) * 60), $b['id']]);
    return (string) $s['url'];
}

/** Check a Checkout session with Stripe; if the card hold went through, mark the booking held. */
function bk_sync_session(array $b, ?array $session = null): array
{
    if ($b['status'] === 'held' || $b['status'] === 'confirmed' || !$b['stripe_session']) {
        return $b;
    }
    $s = $session ?? stripe_api('GET', 'checkout/sessions/' . $b['stripe_session']);
    if (($s['status'] ?? '') !== 'complete' || empty($s['payment_intent'])) {
        return $b;
    }
    $pi = is_array($s['payment_intent']) ? $s['payment_intent']['id'] : (string) $s['payment_intent'];
    $done = Db::run("UPDATE online_bookings SET status = 'held', stripe_pi = ?, held_at = NOW(), updated_at = NOW() WHERE id = ? AND status <> 'held' AND status <> 'confirmed'", [$pi, $b['id']])->rowCount();
    $b = Db::one('SELECT * FROM online_bookings WHERE id = ?', [$b['id']]);
    if ($done) {
        bk_on_held($b);
    }
    return $b;
}

/** Card held: put the parent and children into Ops, and send the "booking received" emails. */
function bk_on_held(array $b): void
{
    try {
        $fid = bk_family($b);
        foreach (bk_children($b) as $k) {
            if (!$k['child_id']) {
                Db::run('UPDATE online_booking_children SET child_id = ? WHERE id = ?', [bk_child($fid, $k), $k['id']]);
            }
        }
        Db::run('UPDATE families SET hot_lead = 0 WHERE id = ?', [$fid]);
        $lines = [];
        foreach (bk_children($b) as $k) {
            $lines[] = $k['first_name'] . ': ' . ($k['programme'] ?? '?') . ' from ' . fdate($k['first_session']);
        }
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'author_name' => 'Online booking',
            'body' => 'Booked online (' . $b['ref'] . '), ' . money(bk_fee_total($b)) . ' held on card, waiting to be confirmed on /bookings.' . "\n" . implode("\n", $lines)
                . ($b['emergency_name'] ? "\nEmergency contact: " . $b['emergency_name'] . ' ' . $b['emergency_phone'] : '')
                . "\nPhoto consent: " . ($b['photo_consent'] ? 'yes' : 'no')]);
    } catch (Throwable $ex) {
        error_log('online booking ' . $b['ref'] . ': ' . $ex);
    }
    bk_mail($b['email'], 'We\'ve received your booking', bk_email_received($b));
    $notify = bk_get('booking_notify');
    if ($notify !== '') {
        bk_mail($notify, 'New online booking to confirm: ' . $b['parent_name'],
            $b['parent_name'] . ' has booked online. Confirm or cancel it in Ops: ' . bk_base_url() . "/bookings\n");
    }
}

function bk_fee_total(array $b): float
{
    return (float) $b['fee'] * (int) Db::value('SELECT COUNT(*) FROM online_booking_children WHERE booking_id = ? AND removed = 0', [$b['id']]);
}

function bk_children(array $b, bool $withRemoved = false): array
{
    return Db::all(
        'SELECT k.*, p.name AS programme, p.day_of_week, p.starts_on, p.ends_on, p.price, p.age_label, p.confirm_info, p.capacity
           FROM online_booking_children k LEFT JOIN programmes p ON p.id = k.programme_id
          WHERE k.booking_id = ?' . ($withRemoved ? '' : ' AND k.removed = 0') . ' ORDER BY k.id',
        [$b['id']]
    );
}

/** Find the parent in Ops (email, then mobile) or add them. */
function bk_family(array $b): int
{
    if ($b['family_id']) {
        return (int) $b['family_id'];
    }
    $f = find_family(strtolower((string) $b['email']), clean_phone((string) $b['phone']));
    if ($f) {
        $fid = (int) $f['id'];
    } else {
        $fid = Db::insert('families', ['kind' => 'parent', 'name' => mb_substr($b['parent_name'], 0, 190), 'email' => $b['email'],
            'phone' => $b['phone'], 'postcode' => $b['postcode'] ?: null, 'privacy_consent' => 1, 'membership_status' => 'New Enquiry']);
        audit('family_created', 'family', $fid, ['from' => 'online booking ' . $b['ref']]);
    }
    Db::run('UPDATE online_bookings SET family_id = ? WHERE id = ?', [$fid, $b['id']]);
    return $fid;
}

/** Find the child in the family (same first name and date of birth, or same first name with no date) or add them. */
function bk_child(int $fid, array $k): int
{
    $id = Db::value('SELECT id FROM children WHERE family_id = ? AND LOWER(first_name) = ? AND (date_of_birth = ? OR date_of_birth IS NULL) ORDER BY date_of_birth IS NULL LIMIT 1',
        [$fid, mb_strtolower(trim($k['first_name'])), $k['date_of_birth']]);
    if ($id) {
        Db::run('UPDATE children SET date_of_birth = COALESCE(date_of_birth, ?) WHERE id = ?', [$k['date_of_birth'], $id]);
        if (trim((string) $k['medical']) !== '') {
            Db::insert('notes', ['related_type' => 'child', 'related_id' => $id, 'author_name' => 'Online booking', 'body' => 'Medical info given when booking online: ' . $k['medical']]);
        }
        return (int) $id;
    }
    $id = Db::insert('children', ['family_id' => $fid, 'first_name' => $k['first_name'], 'last_name' => $k['last_name'] ?: null,
        'date_of_birth' => $k['date_of_birth'], 'medical_info' => trim((string) $k['medical']) !== '' ? $k['medical'] : null]);
    audit('child_created', 'child', $id, ['from' => 'online booking']);
    return $id;
}

/** Pitch and coach worked out from the class name, e.g. "F1. 4.30 Friday (Sep-Dec 2026) Calum P5 NINO". */
function bk_auto_info(string $name): array
{
    $rest = preg_replace('/^.*?\b(Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday)\b/i', '', $name);
    $rest = preg_replace('/\([^)]*?\d{2,4}\)?/', ' ', (string) $rest);
    $pitch = null;
    $coach = [];
    foreach (preg_split('/\s+/', trim((string) $rest)) as $t) {
        if ($t === '') {
            continue;
        }
        if (preg_match('/^P(\d{1,2})$/i', $t, $m)) {
            $pitch = (int) $m[1];
        } elseif (!str_contains($t, '/') && !preg_match('/^(NINOS?|SUPER|MINIS?|MAESTROS?|SP|TBC|GIRLS|HORSFORTH|BOYS|\W+)$/i', $t) && preg_match('/^[A-Za-z]+\d*$/', $t)) {
            $coach[] = ucfirst(strtolower(rtrim($t, '0123456789')));
        }
    }
    return ['pitch' => $pitch, 'coach' => $coach ? implode(' ', $coach) : null];
}

function bk_auto_text(string $name): string
{
    $a = bk_auto_info($name);
    $out = [];
    if ($a['pitch']) {
        $out[] = 'Where: Pitch ' . $a['pitch'] . ', Redcote Lane, Kirkstall, Leeds LS4 2AW';
    }
    if ($a['coach']) {
        $out[] = 'Your coach: ' . $a['coach'];
    }
    return implode("\n", $out);
}

/* ---------- Email ---------- */

function bk_mail(string $to, string $subject, string $body): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $from = bk_get('booking_from', 'bookings@catalansoccer.com');
    $headers = "From: Catalan Soccer <$from>\r\nReply-To: $from\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
    $ok = ops_mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body . "\n\nCatalan Soccer\nKirkstall, Leeds\n", $headers, '-f' . $from);
    if (!$ok) {
        error_log("online booking: mail to $to failed ($subject)");
    }
    return $ok;
}

function bk_email_received(array $b): string
{
    $first = explode(' ', trim($b['parent_name']))[0];
    $kids = implode(' and ', array_column(bk_children($b), 'first_name'));
    return "Hi $first,\n\nThank you for booking a place for $kids with Catalan Soccer.\n\n"
        . 'Your ' . money(bk_fee_total($b)) . " booking fee is being held on your card. We haven't taken the money yet. "
        . "We'll check your booking and confirm it shortly, usually within 24 hours, and send you everything you need for the first session.\n\n"
        . "The booking fee comes off the term fee. Once your place is confirmed, a member of our team will be in touch to arrange the remaining amount owed for the term and to set up your payments.\n\n"
        . "Your booking reference is {$b['ref']}.";
}

function bk_email_confirmed(array $b, array $kids): string
{
    $first = explode(' ', trim($b['parent_name']))[0];
    $out = "Hi $first,\n\nGreat news: your place is confirmed! We've now taken the " . money((float) $b['fee'] * count($kids)) . " booking fee, which comes off the term fee.\n";
    foreach ($kids as $k) {
        $time = function_exists('sib_minutes') ? sib_time_label(sib_minutes((string) $k['programme'])) : '';
        $out .= "\n" . $k['first_name'] . "\nFirst session: " . date('l j F Y', strtotime($k['first_session'])) . ($time ? " at $time" : '') . "\n";
        $info = trim((string) $k['confirm_info']) !== '' ? trim((string) $k['confirm_info']) : bk_auto_text((string) $k['programme']);
        if ($info !== '') {
            $out .= $info . "\n";
        }
    }
    $out .= "\nWhat to bring: football boots or trainers, shin pads, a drink of water and weather-appropriate clothing.\n\n"
        . "A member of our team will be in touch shortly to arrange the remaining amount owed for the term and to set up your payments.\n\nSee you on the pitch!";
    return $out;
}

/* ---------- Public pages ---------- */

function bk_render(string $view, array $data = []): void
{
    header('X-Robots-Tag: noindex');
    render('book/' . $view, $data + ['title' => 'Book a Catalan Class'], 'layout/public');
}

function bk_booking(): array
{
    $ref = (string) input('ref', '');
    $b = preg_match('/^[a-f0-9]{20}$/', $ref) ? Db::one('SELECT * FROM online_bookings WHERE ref = ?', [$ref]) : null;
    if (!$b) {
        bk_render('message', ['heading' => 'Booking not found', 'text' => 'That booking link has expired. Please start again.', 'again' => true]);
        exit;
    }
    return $b;
}

/** Abandoned bookings become hot leads; held cards older than 7 days have expired at Stripe. */
function bk_sweep(): void
{
    foreach (Db::all("SELECT * FROM online_bookings WHERE status IN ('details','checkout') AND updated_at < NOW() - INTERVAL 1 HOUR AND (checkout_until IS NULL OR checkout_until < NOW()) LIMIT 20") as $b) {
        try {
            if ($b['stripe_session'] && bk_get('stripe_secret') !== '') {
                $b2 = bk_sync_session($b);
                if ($b2['status'] === 'held') {
                    continue;
                }
            }
            $fid = bk_family($b);
            Db::run('UPDATE families SET hot_lead = 1 WHERE id = ?', [$fid]);
            bk_children_to_family($b, $fid);
            $kids = bk_children($b);
            Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'author_name' => 'Online booking',
                'body' => 'Abandoned online booking: filled in their details but didn\'t pay. ' . implode(', ', array_map(fn($k) => $k['first_name'] . ' (' . ($k['date_of_birth'] ? 'born ' . date('j M Y', strtotime((string) $k['date_of_birth'])) . ', ' : '') . ($k['age_group'] ?: '?') . ($k['programme'] ? ', ' . $k['programme'] : '') . ')', $kids))
                    . '. Phone ' . $b['phone'] . '.']);
            Db::run("UPDATE online_bookings SET status = 'abandoned' WHERE id = ?", [$b['id']]);
        } catch (Throwable $ex) {
            error_log('online booking sweep: ' . $ex);
        }
    }
    // Earlier abandoned bookings whose children were never added to the parent's account
    foreach (Db::all("SELECT DISTINCT b.* FROM online_bookings b JOIN online_booking_children k ON k.booking_id = b.id AND k.removed = 0 AND k.child_id IS NULL
                      WHERE b.status = 'abandoned' AND b.family_id IS NOT NULL LIMIT 50") as $b) {
        try {
            bk_children_to_family($b, (int) $b['family_id']);
        } catch (Throwable $ex) {
            error_log('online booking children: ' . $ex);
        }
    }
    Db::run("UPDATE online_bookings SET status = 'expired' WHERE status = 'held' AND held_at < NOW() - INTERVAL 7 DAY");
}

/** Add the booking's children (name, date of birth, medical info) to the parent's Ops account. */
function bk_children_to_family(array $b, int $fid): void
{
    foreach (bk_children($b) as $k) {
        if (!$k['child_id']) {
            Db::run('UPDATE online_booking_children SET child_id = ? WHERE id = ?', [bk_child($fid, $k), $k['id']]);
        }
    }
}

/** GET /book */
function book_start(): void
{
    bk_sweep();
    $classes = bk_classes();
    bk_render('start', ['old' => $_SESSION['book_old'] ?? [], 'error' => $_SESSION['book_error'] ?? null, 'open' => (bool) $classes,
        'groups' => bk_groups(), 'fee' => bk_fee()]);
    unset($_SESSION['book_old'], $_SESSION['book_error']);
}

/** POST /book — details in; on to choosing classes. */
function book_start_save(): void
{
    $in = fn(string $k, int $len = 190) => mb_substr(trim((string) ($_POST[$k] ?? '')), 0, $len);
    $back = function (string $msg) {
        $_SESSION['book_old'] = $_POST;
        $_SESSION['book_error'] = $msg;
        redirect('/book');
    };
    if ($in('website') !== '') { // honeypot
        redirect('/book');
    }
    $name = $in('parent_name');
    $email = strtolower($in('email'));
    $phone = $in('phone', 40);
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen(preg_replace('/\D/', '', $phone)) < 10) {
        $back('Please enter your name, a valid email address and your mobile number.');
    }
    if (empty($_POST['privacy'])) {
        $back('Please tick to agree to our privacy policy.');
    }
    $kids = [];
    foreach ((array) ($_POST['child'] ?? []) as $c) {
        $first = mb_substr(trim((string) ($c['first'] ?? '')), 0, 120);
        if ($first === '') {
            continue;
        }
        $dob = parse_dob((string) ($c['dob'] ?? ''));
        if (!$dob) {
            $back("Please enter $first's date of birth.");
        }
        $g = bk_group_for($dob);
        if (!$g) {
            $back("Sorry, we don't have online classes for $first's age. Please call us and we'll help.");
        }
        $kids[] = ['first_name' => $first, 'last_name' => mb_substr(trim((string) ($c['last'] ?? '')), 0, 120) ?: null, 'date_of_birth' => $dob,
            'age_group' => $g['label'], 'medical' => mb_substr(trim((string) ($c['medical'] ?? '')), 0, 2000) ?: null];
        if (count($kids) >= 4) {
            break;
        }
    }
    if (!$kids) {
        $back('Please add at least one child.');
    }
    $ref = bin2hex(random_bytes(10));
    $id = Db::insert('online_bookings', ['ref' => $ref, 'parent_name' => $name, 'email' => $email, 'phone' => $phone,
        'postcode' => strtoupper($in('postcode', 20)) ?: null, 'emergency_name' => $in('emergency_name') ?: null,
        'emergency_phone' => $in('emergency_phone', 40) ?: null, 'photo_consent' => empty($_POST['photo']) ? 0 : 1,
        'fee' => bk_fee(), 'ip' => $_SERVER['REMOTE_ADDR'] ?? null]);
    foreach ($kids as $k) {
        Db::insert('online_booking_children', $k + ['booking_id' => $id]);
    }
    redirect('/book/classes?ref=' . $ref);
}

/** GET /book/classes — pick a class for each child. */
function book_classes(): void
{
    $b = bk_booking();
    if (!in_array($b['status'], ['details', 'checkout'], true)) {
        redirect('/book/done?ref=' . $b['ref']);
    }
    $classes = bk_classes((int) $b['id']);
    $kids = bk_children($b);
    foreach ($kids as $i => $k) {
        $g = null;
        foreach (bk_groups() as $gg) {
            if ($gg['label'] === $k['age_group']) {
                $g = $gg;
            }
        }
        $opts = $g ? array_filter($classes, fn($c) => bk_class_in_group($c, $g)) : [];
        if (!empty($k['date_of_birth'])) {
            // Go on the ages of the children actually in each class (within 18 months), not the class name.
            // Classes with no ages known fall back to the age-group code in the name.
            $age = bk_age_exact((string) $k['date_of_birth']);
            $avg = bk_class_avg_ages();
            $fit = array_filter($classes, fn($c) => isset($avg[(int) $c['id']]) ? class_age_fits($avg[(int) $c['id']], $age) : ($g && bk_class_in_group($c, $g)));
            if ($fit) {
                $opts = $fit;
            } else { // nothing close: offer the nearest few rather than nothing
                $near = array_filter($classes, fn($c) => isset($avg[(int) $c['id']]));
                uasort($near, fn($a, $b) => abs($avg[(int) $a['id']] - $age) <=> abs($avg[(int) $b['id']] - $age));
                $opts = array_slice($near, 0, 3, true) ?: $opts;
            }
        }
        $kids[$i]['options'] = $opts;
    }
    bk_render('classes', ['b' => $b, 'kids' => $kids, 'error' => $_SESSION['book_error'] ?? null, 'fee' => (float) $b['fee']]);
    unset($_SESSION['book_error']);
}

/** POST /book/classes */
function book_classes_save(): void
{
    $b = bk_booking();
    if (!in_array($b['status'], ['details', 'checkout'], true)) {
        redirect('/book/done?ref=' . $b['ref']);
    }
    $classes = bk_classes((int) $b['id']);
    $pick = (array) ($_POST['class'] ?? []);
    $start = (array) ($_POST['start'] ?? []);
    $need = [];
    $plan = [];
    foreach (bk_children($b) as $k) {
        $pid = (int) ($pick[$k['id']] ?? 0);
        if (!isset($classes[$pid])) {
            $_SESSION['book_error'] = 'Please choose a class for ' . $k['first_name'] . '.';
            redirect('/book/classes?ref=' . $b['ref']);
        }
        $dates = $classes[$pid]['dates'];
        $date = $dates[min(count($dates) - 1, max(0, (int) ($start[$k['id']] ?? 0)))];
        $need[$pid] = ($need[$pid] ?? 0) + 1;
        $plan[] = [$k['id'], $pid, $date];
    }
    foreach ($need as $pid => $n) {
        if ($classes[$pid]['spaces'] < $n) {
            $_SESSION['book_error'] = 'Sorry, ' . bk_class_title($classes[$pid]) . ' doesn\'t have ' . ($n > 1 ? "$n spaces" : 'a space') . ' left. Please choose another class.';
            redirect('/book/classes?ref=' . $b['ref']);
        }
    }
    foreach ($plan as [$kid, $pid, $date]) {
        Db::run('UPDATE online_booking_children SET programme_id = ?, first_session = ? WHERE id = ?', [$pid, $date, $kid]);
    }
    Db::run("UPDATE online_bookings SET status = 'checkout', updated_at = NOW() WHERE id = ?", [$b['id']]);
    redirect('/book/pay?ref=' . $b['ref']);
}

/** GET /book/pay — check the booking, then a link to Stripe to hold the fee. */
function book_pay(): void
{
    $b = bk_booking();
    if (!in_array($b['status'], ['details', 'checkout', 'expired', 'abandoned'], true)) {
        redirect('/book/done?ref=' . $b['ref']);
    }
    $kids = bk_children($b);
    foreach ($kids as $k) {
        if (!$k['programme_id']) {
            redirect('/book/classes?ref=' . $b['ref']);
        }
    }
    $error = null;
    $url = null;
    try {
        if ($b['stripe_session'] && $b['status'] !== 'details') {
            $b = bk_sync_session($b);
            if ($b['status'] === 'held') {
                redirect('/book/done?ref=' . $b['ref']);
            }
        }
        // The place stays held while paying; a re-visit after the time is up re-checks there's still room.
        if (!$b['checkout_until'] || strtotime($b['checkout_until']) < time() + 120) {
            foreach ($kids as $k) {
                $c = Db::one('SELECT * FROM programmes WHERE id = ?', [$k['programme_id']]);
                $same = count(array_filter($kids, fn($x) => $x['programme_id'] === $k['programme_id']));
                if (bk_capacity($c) - bk_taken((int) $c['id'], (int) $b['id']) < $same) {
                    $_SESSION['book_error'] = 'Sorry, the class you chose for ' . $k['first_name'] . ' has just filled up. Please choose another.';
                    Db::run("UPDATE online_bookings SET status = 'details' WHERE id = ?", [$b['id']]);
                    redirect('/book/classes?ref=' . $b['ref']);
                }
            }
            $url = bk_checkout($b);
        } else {
            $url = $b['checkout_url'];
        }
    } catch (RuntimeException $ex) {
        error_log('online booking pay: ' . $ex->getMessage());
        $error = 'Sorry, card payments aren\'t available right now. Please try again shortly or give us a call.';
    }
    $classes = [];
    foreach ($kids as $k) {
        $c = ['name' => (string) $k['programme'], 'day_of_week' => $k['day_of_week'], 'age_label' => $k['age_label']];
        $classes[$k['id']] = bk_class_title($c + ['label' => bk_class_label($c)]);
    }
    bk_render('pay', ['b' => $b, 'kids' => $kids, 'classes' => $classes, 'url' => $url, 'error' => $error, 'total' => bk_fee_total($b)]);
}

/** GET /book/done — back from Stripe. */
function book_done(): void
{
    $b = bk_booking();
    try {
        $b = bk_sync_session($b);
    } catch (RuntimeException $ex) {
        error_log('online booking done: ' . $ex->getMessage());
    }
    if (!in_array($b['status'], ['held', 'confirmed'], true)) {
        redirect('/book/pay?ref=' . $b['ref']);
    }
    bk_render('done', ['b' => $b, 'kids' => bk_children($b), 'total' => bk_fee_total($b)]);
}

/** POST /api/stripe — Stripe webhook (checkout.session.completed). */
function api_stripe(): void
{
    $payload = (string) file_get_contents('php://input');
    $secrets = array_values(array_filter([bk_get('stripe_webhook_secret'), bk_get('stripe_webhook_secret_live')])); // test + live destinations (20 Nov 2026)
    $sig = (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
    $t = null;
    $v1 = [];
    foreach (explode(',', $sig) as $part) {
        [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
        if ($k === 't') {
            $t = (int) $v;
        } elseif ($k === 'v1') {
            $v1[] = $v;
        }
    }
    $ok = false;
    foreach ($secrets as $secret) if ($t && abs(time() - $t) < 600) {
        $expect = hash_hmac('sha256', $t . '.' . $payload, $secret);
        foreach ($v1 as $v) {
            $ok = $ok || hash_equals($expect, $v);
        }
    }
    if (!$ok) {
        api_json(['ok' => false, 'error' => 'bad signature'], 400);
    }
    $ev = json_decode($payload, true) ?: [];
    if (($ev['type'] ?? '') === 'checkout.session.completed') {
        $s = $ev['data']['object'] ?? [];
        $ref = (string) ($s['client_reference_id'] ?? ($s['metadata']['booking'] ?? ''));
        $b = $ref !== '' ? Db::one('SELECT * FROM online_bookings WHERE ref = ?', [$ref]) : null;
        if ($b) {
            if ($b['stripe_session'] !== ($s['id'] ?? '')) {
                Db::run('UPDATE online_bookings SET stripe_session = ? WHERE id = ?', [$s['id'], $b['id']]);
                $b['stripe_session'] = $s['id'];
            }
            bk_sync_session($b, $s);
        } elseif (strncmp($ref, 'pcamp-', 6) === 0) {
            // Camp days booked in the parent account (21 Dec 2026, portal/camps.php). A failure answers 500 so Stripe tries again.
            try {
                require_once dirname(__DIR__) . '/portal/camps.php';
                pcamp_settle_session(Db::pdo(), $s);
            } catch (Throwable $ex) {
                error_log('ops parent account camp stripe: ' . $ex->getMessage());
                api_json(['ok' => false], 500);
            }
        } elseif (strncmp($ref, 'pinv-', 5) === 0) {
            // One-off invoices paid in the parent account (21 Dec 2026, portal/pay.php). A failure answers 500 so Stripe tries again.
            try {
                require_once dirname(__DIR__) . '/portal/pay.php';
                ppay_settle_session(Db::pdo(), $s);
            } catch (Throwable $ex) {
                error_log('ops parent account invoice stripe: ' . $ex->getMessage());
                api_json(['ok' => false], 500);
            }
        } elseif (function_exists('mc_stripe_paid')) {
            // Catalan Masterclass payment links (8 Dec 2026, controllers/masterclass.php)
            try {
                mc_stripe_paid($s);
            } catch (Throwable $ex) {
                error_log('ops masterclass stripe: ' . $ex->getMessage());
            }
        }
    }
    api_json(['ok' => true]);
}
