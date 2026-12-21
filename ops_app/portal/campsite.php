<?php
/**
 * Camps tab in the parent account (21 Dec 2026): pick camp days for each child, see the price, then pay by card
 * (Stripe), on the day, or by childcare vouchers / Tax-Free Childcare. The booking rules live in camps.php.
 */

require_once PA_APP . '/camps.php';

const PA_CAMP_TIMES = '10am to 3pm';
const PA_CAMP_PLACE = 'Goals Leeds, Redcote Lane, Leeds LS4 2AW';

/** Is the Camps tab on for the signed-in family? */
function pa_camps_on(): bool
{
    static $on = null;
    if ($on === null) {
        $f = pa_family();
        try {
            $on = $f ? pcamp_enabled(pa_db(), (int) $f['id']) : strtolower(pa_setting('portal_camps', 'off')) === 'on';
        } catch (Throwable $ex) {
            error_log('parent account camps: ' . $ex->getMessage());
            $on = false;
        }
    }
    return $on;
}

function pa_camps_family(): array
{
    $f = pa_require_family();
    if (!pa_camps_on()) {
        pa_not_found();
        exit;
    }
    return $f;
}

/** "Mon 21 Dec to Wed 30 Dec" */
function pa_camp_range(array $camp): string
{
    $keys = array_keys($camp['days']);
    $a = (string) reset($keys);
    $b = (string) end($keys);
    return $a === $b ? pcamp_day_label($a) : pcamp_day_label($a) . ' to ' . pcamp_day_label($b);
}

/** GET /camps : open camps, and the family's camp days. */
function pa_page_camps(): void
{
    $f = pa_camps_family();
    $db = pa_db();
    $today = date('Y-m-d');
    $kids = pcamp_kids($db, (int) $f['id']);
    $camps = pcamp_open_camps($db, $today);
    $mine = pcamp_family_days($db, (int) $f['id'], $kids, $today);
    $member = false;
    foreach ($kids as $k) {
        $member = $member || $k['member'];
    }
    pa_render('camps', ['title' => 'Camps', 'tab' => 'camps', 'camps' => $camps, 'mine' => $mine, 'rates' => pcamp_rates($db), 'member' => $member, 'kids' => $kids]);
}

/** GET /camps/{id} : tick the days. */
function pa_page_camp_book(int $campId, array $post = [], string $error = ''): void
{
    $f = pa_camps_family();
    $db = pa_db();
    $today = date('Y-m-d');
    $camp = pcamp_camp($db, $campId, $today);
    if (!$camp) {
        pa_render('message', ['title' => 'Camp', 'tab' => 'camps', 'heading' => 'That camp isn’t open for booking', 'text' => 'Its days may have gone, or it may be full.', 'back' => '/camps']);
        return;
    }
    $kids = pcamp_kids($db, (int) $f['id']);
    $keys = array_keys($camp['days']);
    $booked = pcamp_booked($db, array_keys($kids), (string) reset($keys), (string) end($keys));
    $weeks = [];
    foreach ($camp['days'] as $d) {
        $weeks[$d['week']][] = $d;
    }
    pa_render('camp_book', ['title' => $camp['title'], 'tab' => 'camps', 'camp' => $camp, 'kids' => $kids, 'weeks' => $weeks, 'booked' => $booked,
        'rates' => pcamp_rates($db), 'post' => $post, 'error' => $error]);
}

/** POST /camps/{id} : price what they ticked, then on to paying. */
function pa_post_camp_book(int $campId): void
{
    pa_check_csrf();
    $f = pa_camps_family();
    $db = pa_db();
    if (pa_attempts('camp', 60) >= 40) {
        pa_render('message', ['title' => 'Please wait', 'tab' => 'camps', 'heading' => 'Too many tries', 'text' => 'Please wait a little and try again, or call us and we’ll book it.', 'back' => '/camps']);
        return;
    }
    pa_attempt('camp', (int) $f['id'], true);
    $camp = pcamp_camp($db, $campId, date('Y-m-d'));
    if (!$camp) {
        pa_redirect('/camps');
    }
    $kids = pcamp_kids($db, (int) $f['id']);
    $q = pcamp_quote($db, $camp, $kids, $_POST);
    if (!$q['lines']) {
        pa_page_camp_book($campId, $_POST, 'Tick at least one day.');
        return;
    }
    $ref = pcamp_order_create($db, (int) $f['id'], $campId, $q);
    pa_redirect('/camps/order/' . $ref);
}

function pa_camp_order_or_404(array $f, string $ref): array
{
    $o = pcamp_order(pa_db(), $ref, (int) $f['id']);
    if (!$o) {
        pa_not_found();
        exit;
    }
    return $o;
}

/** GET /camps/order/{ref} : the price, and how to pay. */
function pa_page_camp_order(string $ref, string $error = ''): void
{
    $f = pa_camps_family();
    $db = pa_db();
    $o = pa_camp_order_or_404($f, $ref);
    if ($o['status'] === 'booked') {
        pa_redirect('/camps/done/' . $ref);
    }
    $today = date('Y-m-d');
    $kids = pcamp_kids($db, (int) $f['id']);
    $m = pcamp_methods($db, (int) $f['id'], $kids, $o, $today, pcamp_stripe_ready($db));
    $camp = pa_one('SELECT id, title FROM camps WHERE id = ?', [(int) $o['camp_id']]);
    $stale = $o['lines'] && $m['first'] <= $today;
    pa_render('camp_order', ['title' => 'Pay for camp', 'tab' => 'camps', 'o' => $o, 'm' => $m, 'camp' => $camp, 'rates' => pcamp_rates($db), 'error' => $error, 'stale' => $stale]);
}

/** POST /camps/order/{ref}/pay : card (to Stripe), on the day, or vouchers / Tax-Free Childcare. */
function pa_post_camp_pay(string $ref): void
{
    pa_check_csrf();
    $f = pa_camps_family();
    $db = pa_db();
    $o = pa_camp_order_or_404($f, $ref);
    if ($o['status'] === 'booked') {
        pa_redirect('/camps/done/' . $ref);
    }
    $today = date('Y-m-d');
    $kids = pcamp_kids($db, (int) $f['id']);
    $m = pcamp_methods($db, (int) $f['id'], $kids, $o, $today, pcamp_stripe_ready($db));
    if (!$o['lines'] || $m['first'] <= $today) {
        pa_page_camp_order($ref, 'Those days have started. Please pick your days again.');
        return;
    }
    $how = (string) ($_POST['how'] ?? '');
    if ($how === 'scheme') {
        $how = (string) ($_POST['scheme'] ?? '') === 'tfc' ? 'tfc' : 'ccv';
    }
    if (!in_array($how, ['card', 'day', 'ccv', 'tfc'], true) || empty($m[$how])) {
        pa_page_camp_order($ref, $how === 'day' ? 'Paying on the day isn’t open for this booking. Please pay in advance.' : 'That way of paying isn’t open for these days.');
        return;
    }
    $fam = pa_one('SELECT id, name, email, email2 FROM families WHERE id = ?', [(int) $f['id']]);
    if ($how === 'card') {
        $emails = pa_leave_parent_emails($fam);
        try {
            $url = pcamp_checkout($db, $o, (string) ($emails[0] ?? ''), PA_SITE);
        } catch (Throwable $ex) {
            error_log('parent account camps checkout: ' . $ex->getMessage());
            pa_page_camp_order($ref, 'Sorry, card payments aren’t working just now. Please try again in a minute, or pick another way to pay.');
            return;
        }
        header('Location: ' . $url, true, 303);
        exit;
    }
    $schemeRef = substr(trim(preg_replace('/\s+/', ' ', (string) ($_POST['scheme_ref'] ?? ''))), 0, 60);
    try {
        $r = pcamp_book($db, $ref, $how, ['scheme_ref' => $how === 'tfc' ? $schemeRef : '']);
    } catch (Throwable $ex) {
        error_log('parent account camps book: ' . $ex->getMessage());
        pa_page_camp_order($ref, 'Sorry, that didn’t book. Please try again, or call us and we’ll sort it.');
        return;
    }
    pa_redirect('/camps/done/' . $ref);
}

/** GET /camps/paid/{ref}?session_id= : back from Stripe. Book it now if the webhook hasn't already. */
function pa_page_camp_paid(string $ref): void
{
    $f = pa_camps_family();
    $db = pa_db();
    $o = pa_camp_order_or_404($f, $ref);
    if ($o['status'] !== 'booked' && (string) $o['stripe_session'] !== '') {
        try {
            pcamp_settle_session($db, pcamp_stripe($db, 'GET', 'checkout/sessions/' . rawurlencode((string) $o['stripe_session'])));
        } catch (Throwable $ex) {
            error_log('parent account camps paid: ' . $ex->getMessage());
        }
        $o = pcamp_order($db, $ref, (int) $f['id']);
    }
    if ($o['status'] === 'booked') {
        pa_redirect('/camps/done/' . $ref);
    }
    pa_render('message', ['title' => 'Checking your payment', 'tab' => 'camps', 'heading' => 'We’re checking your payment',
        'text' => 'This usually takes a few seconds. Refresh this page in a moment. If you didn’t finish paying, go back to your booking and try again.', 'back' => '/camps/order/' . $ref]);
}

/** GET /camps/done/{ref} : booked. */
function pa_page_camp_done(string $ref): void
{
    $f = pa_camps_family();
    $o = pa_camp_order_or_404($f, $ref);
    if ($o['status'] !== 'booked') {
        pa_redirect('/camps/order/' . $ref);
    }
    $r = pcamp_result($o);
    try {
        pcamp_send_confirmation(pa_db(), $ref); // in case it wasn't sent when it was booked
    } catch (Throwable $ex) {
        error_log('parent account camps email: ' . $ex->getMessage());
    }
    $camp = pa_one('SELECT id, title FROM camps WHERE id = ?', [(int) $o['camp_id']]);
    pa_render('camp_done', ['title' => 'Camp booked', 'tab' => 'camps', 'o' => $o, 'r' => $r, 'camp' => $camp]);
}
