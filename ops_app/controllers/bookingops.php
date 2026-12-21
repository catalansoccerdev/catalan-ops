<?php
declare(strict_types=1);

/* Ops side of online class booking: /bookings (confirm, move, cancel) and Admin → Online booking settings. */

function bkops_booking(int $id): array
{
    return Db::one('SELECT * FROM online_bookings WHERE id = ?', [$id]) ?? not_found();
}

/** GET /bookings */
function bookings_index(): void
{
    Auth::require();
    bk_sweep();
    $load = function (string $where, int $limit = 100): array {
        $rows = Db::all("SELECT b.*, f.name AS family, u.name AS confirmed_name FROM online_bookings b
            LEFT JOIN families f ON f.id = b.family_id LEFT JOIN users u ON u.id = b.confirmed_by
            WHERE $where LIMIT $limit");
        foreach ($rows as $i => $b) {
            $rows[$i]['kids'] = bk_children($b);
            foreach ($rows[$i]['kids'] as $j => $k) {
                $rows[$i]['kids'][$j]['inv'] = $k['invoice_id'] ? Db::one('SELECT id, total, paid_amount, status FROM invoices WHERE id = ?', [$k['invoice_id']]) : null;
            }
        }
        return $rows;
    };
    $held = $load("b.status = 'held' ORDER BY b.held_at");
    $expired = $load("b.status = 'expired' ORDER BY b.held_at DESC", 50);
    $confirmed = $load("b.status = 'confirmed' AND b.balance_done = 0 ORDER BY b.confirmed_at DESC", 100);
    $paying = $load("b.status IN ('details','checkout') ORDER BY b.updated_at DESC", 50);
    $recent = $load("b.status IN ('cancelled','abandoned') AND b.updated_at > NOW() - INTERVAL 30 DAY ORDER BY b.updated_at DESC", 50);
    $period = in_array((string) input('p', '30'), ['7', '30', 'month', 'all'], true) ? (string) input('p', '30') : '30';
    render('bookings/index', ['title' => 'Online bookings', 'ov' => bk_overview($period), 'period' => $period, 'held' => $held, 'expired' => $expired, 'confirmed' => $confirmed,
        'paying' => $paying, 'recent' => $recent, 'classes' => bk_classes(), 'stripeReady' => bk_get('stripe_secret') !== '',
        'testMode' => str_starts_with(bk_get('stripe_secret'), 'sk_test')]);
}

/** POST /bookings/{id}/confirm — charge the held fee, enrol, raise the term invoice, record the fee on it, email the parent. */
function bookings_confirm(int $id): void
{
    Auth::require();
    $b = bkops_booking($id);
    if ($b['status'] !== 'held') {
        flash('That booking isn\'t waiting to be confirmed.', 'bad');
        redirect('/bookings');
    }
    $kids = bk_children($b);
    // Never more than the class limit.
    $per = [];
    foreach ($kids as $k) {
        if (!$k['programme_id'] || !$k['first_session']) {
            flash('Pick a class and first session for ' . $k['first_name'] . ' first.', 'bad');
            redirect('/bookings');
        }
        $per[(int) $k['programme_id']] = ($per[(int) $k['programme_id']] ?? 0) + 1;
    }
    foreach ($per as $pid => $n) {
        $c = Db::one('SELECT * FROM programmes WHERE id = ?', [$pid]);
        if (bk_taken($pid, $id) + $n > bk_capacity($c)) {
            flash($c['name'] . ' is full (' . bk_capacity($c) . ' max). Move the child to another class or cancel the booking.', 'bad');
            redirect('/bookings');
        }
    }
    $fee = (float) $b['fee'];
    $amount = round($fee * count($kids), 2);
    try {
        $pi = stripe_api('GET', 'payment_intents/' . $b['stripe_pi']);
        if (($pi['status'] ?? '') === 'requires_capture') {
            $pi = stripe_api('POST', 'payment_intents/' . $b['stripe_pi'] . '/capture', ['amount_to_capture' => (int) round($amount * 100)]);
        }
        if (($pi['status'] ?? '') !== 'succeeded') {
            if (in_array($pi['status'] ?? '', ['canceled', 'requires_payment_method'], true)) {
                Db::run("UPDATE online_bookings SET status = 'expired' WHERE id = ?", [$id]);
                flash('The card hold has expired or been released, so nothing was charged. Send the parent a new payment link.', 'bad');
            } else {
                flash('Stripe says the payment is "' . ($pi['status'] ?? '?') . '", so the booking wasn\'t confirmed.', 'bad');
            }
            redirect('/bookings');
        }
        $captured = round(((int) ($pi['amount_received'] ?? $amount * 100)) / 100, 2);
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'bad');
        redirect('/bookings');
    }

    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $fid = bk_family($b);
        $family = Db::one('SELECT * FROM families WHERE id = ?', [$fid]);
        $left = $captured;
        foreach ($kids as $k) {
            $p = Db::one('SELECT * FROM programmes WHERE id = ?', [$k['programme_id']]);
            $childId = $k['child_id'] ?: bk_child($fid, $k);
            $existing = Db::one('SELECT * FROM enrolments WHERE programme_id = ? AND child_id = ?', [$p['id'], $childId]);
            if ($existing && $existing['status'] === 'active') {
                $enrolmentId = (int) $existing['id'];
            } elseif ($existing) {
                Db::run("UPDATE enrolments SET status = 'active', left_on = NULL, left_reason = NULL, moved_to = NULL, not_renewing = 0,
                    not_renewing_reason = NULL, not_renewing_on = NULL, joined_on = ? WHERE id = ?", [$k['first_session'], $existing['id']]);
                $enrolmentId = (int) $existing['id'];
            } else {
                $enrolmentId = Db::insert('enrolments', ['programme_id' => $p['id'], 'child_id' => $childId, 'family_id' => $fid,
                    'status' => 'active', 'joined_on' => $k['first_session']]);
            }
            Db::run('UPDATE enrolments SET trial = 0, trial_on = NULL WHERE id = ?', [$enrolmentId]);
            // Term invoice: an open one for this place, else a new one priced for the sessions from their first session.
            $invoiceId = (int) (Db::value("SELECT id FROM invoices WHERE enrolment_id = ? AND status IN ('not_paid','part_paid') ORDER BY id LIMIT 1", [$enrolmentId]) ?: 0);
            if (!$invoiceId && $p['price'] !== null && (float) $p['price'] > 0) {
                $total = (float) $p['price'];
                $note = null;
                $s = class_sessions_left($p, $k['first_session']);
                if ($s && $s[1] > 0 && $s[0] < $s[1]) {
                    $total = round($total * $s[0] / $s[1], 2);
                    $note = 'Joined part way through term: ' . $s[0] . ' of ' . $s[1] . ' sessions (class price ' . money($p['price']) . ').';
                }
                $invoiceId = invoice_create(['family_id' => $fid, 'programme_id' => $p['id'], 'enrolment_id' => $enrolmentId, 'description' => null,
                    'total' => $total, 'method' => ($family['dd_status'] ?? '') === 'DD' ? 'DIRECT_DEBIT' : null,
                    'issued_on' => date('Y-m-d'), 'notes' => trim('Online booking ' . $b['ref'] . '. ' . ($note ?? ''))]);
            }
            $pay = min($fee, $left);
            if ($pay > 0 && $invoiceId) {
                Db::insert('invoice_payments', ['invoice_id' => $invoiceId, 'amount' => $pay, 'paid_on' => date('Y-m-d'), 'method' => 'CARD',
                    'note' => 'Online booking fee (Stripe)', 'user_id' => Auth::id(), 'source' => 'stripe', 'ext_ref' => 'ST:' . $b['stripe_pi']]);
                invoice_apply_payment_change($invoiceId, $pay);
            } elseif ($pay > 0) {
                credit_add($fid, $pay, 'Online booking fee for ' . $k['first_name'] . ' (' . $p['name'] . ') — no term invoice yet');
            }
            $left = round($left - $pay, 2);
            Db::run('UPDATE online_booking_children SET child_id = ?, enrolment_id = ?, invoice_id = ? WHERE id = ?',
                [$childId, $enrolmentId, $invoiceId ?: null, $k['id']]);
            enrolment_note($childId, 'Enrolled in ' . $p['name'] . ' from an online booking (' . $b['ref'] . '). First session ' . fdate($k['first_session']) . '. '
                . money($pay) . ' booking fee taken by card.');
            audit('enrolled', 'child', $childId, ['programme_id' => (int) $p['id'], 'invoice_id' => $invoiceId ?: null, 'online_booking' => $b['ref']]);
        }
        Db::run("UPDATE online_bookings SET status = 'confirmed', confirmed_at = NOW(), confirmed_by = ?, captured = ?, updated_at = NOW() WHERE id = ?",
            [Auth::id(), $captured, $id]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        error_log('confirm booking ' . $b['ref'] . ': ' . $ex);
        flash('The fee was charged (' . money($captured) . ') but Ops couldn\'t finish the enrolment: ' . $ex->getMessage() . '. Enrol the child by hand and record the payment.', 'bad');
        redirect('/bookings');
    }
    foreach ($kids as $k) {
        try {
            if (function_exists('membership_sync_child')) {
                membership_sync_child((int) Db::value('SELECT child_id FROM online_booking_children WHERE id = ?', [$k['id']]));
            }
        } catch (Throwable $ex) {
            error_log('membership sync after booking: ' . $ex);
        }
    }
    $sent = bk_mail($b['email'], 'Your place is confirmed', bk_email_confirmed($b, $kids));
    audit('online_booking_confirmed', 'family', (int) Db::value('SELECT family_id FROM online_bookings WHERE id = ?', [$id]), ['ref' => $b['ref'], 'captured' => $captured]);
    flash('Confirmed: ' . money($captured) . ' charged, ' . implode(', ', array_column($kids, 'first_name')) . ' enrolled and the fee recorded on the term invoice.'
        . ($sent ? ' Confirmation email sent.' : ' The confirmation email could not be sent; please email the parent.'));
    redirect('/bookings');
}

/** POST /bookings/{id}/cancel — release the card hold. */
function bookings_cancel(int $id): void
{
    Auth::require();
    $b = bkops_booking($id);
    if (!in_array($b['status'], ['held', 'expired', 'details', 'checkout'], true)) {
        flash('That booking can\'t be cancelled now.', 'bad');
        redirect('/bookings');
    }
    if ($b['status'] === 'held' && $b['stripe_pi']) {
        try {
            $pi = stripe_api('GET', 'payment_intents/' . $b['stripe_pi']);
            if (($pi['status'] ?? '') === 'requires_capture') {
                stripe_api('POST', 'payment_intents/' . $b['stripe_pi'] . '/cancel');
            } elseif (($pi['status'] ?? '') === 'succeeded') {
                flash('That payment has already been taken, so it can\'t just be released. Refund it in Stripe.', 'bad');
                redirect('/bookings');
            }
        } catch (RuntimeException $ex) {
            flash($ex->getMessage(), 'bad');
            redirect('/bookings');
        }
    }
    $reason = mb_substr(trim((string) input('reason', '')), 0, 255) ?: null;
    Db::run("UPDATE online_bookings SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = ?, cancel_reason = ?, updated_at = NOW() WHERE id = ?",
        [Auth::id(), $reason, $id]);
    if ($b['family_id']) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $b['family_id'], 'user_id' => Auth::id(),
            'body' => 'Online booking ' . $b['ref'] . ' cancelled' . ($b['status'] === 'held' ? ' and the card hold released' : '') . ($reason ? ': ' . $reason : '.')]);
    }
    $mailed = false;
    if (input('email') === '1') {
        $first = explode(' ', trim($b['parent_name']))[0];
        $mailed = bk_mail($b['email'], 'Your booking', "Hi $first,\n\nWe're sorry, but we haven't been able to confirm your booking ({$b['ref']})."
            . ($b['status'] === 'held' ? ' The booking fee held on your card has been released, so you won\'t be charged. Depending on your bank it can take a few days to disappear from your statement.' : '')
            . ($reason ? "\n\n$reason" : '') . "\n\nIf you'd like to talk about other classes, just reply to this email or give us a call.");
    }
    audit('online_booking_cancelled', 'family', $b['family_id'] ? (int) $b['family_id'] : null, ['ref' => $b['ref']]);
    flash('Booking cancelled' . ($b['status'] === 'held' ? ' and the hold released' : '') . '.' . ($mailed ? ' Parent emailed.' : ''));
    redirect('/bookings');
}

/** POST /bookings/children/{id}/move — change a child's class or first session before confirming. */
function bookings_child_move(int $kid): void
{
    Auth::require();
    $k = Db::one('SELECT * FROM online_booking_children WHERE id = ?', [$kid]) ?? not_found();
    $b = bkops_booking((int) $k['booking_id']);
    if (!in_array($b['status'], ['held', 'expired'], true) || $k['removed']) {
        flash('That booking can\'t be changed now.', 'bad');
        redirect('/bookings');
    }
    $c = Db::one("SELECT * FROM programmes WHERE id = ? AND type = 'class' AND archived = 0 AND status IN ('live','pending')", [(int) input('programme_id', 0)]);
    if (!$c) {
        flash('Pick a class.', 'bad');
        redirect('/bookings');
    }
    if ((int) $c['id'] !== (int) $k['programme_id']) {
        $mine = (int) Db::value('SELECT COUNT(*) FROM online_booking_children WHERE booking_id = ? AND removed = 0 AND programme_id = ?', [$b['id'], $c['id']]);
        if (bk_taken((int) $c['id'], (int) $b['id']) + $mine + 1 > bk_capacity($c)) {
            flash($c['name'] . ' is full.', 'bad');
            redirect('/bookings');
        }
    }
    $date = (string) input('first_session', '');
    $dates = bk_dates($c, 20, date('Y-m-d'));
    if (!in_array($date, $dates, true)) {
        $date = $dates[0] ?? null;
    }
    if (!$date) {
        flash('That class has no sessions left this term.', 'bad');
        redirect('/bookings');
    }
    Db::run('UPDATE online_booking_children SET programme_id = ?, first_session = ? WHERE id = ?', [$c['id'], $date, $kid]);
    audit('online_booking_moved', 'family', $b['family_id'] ? (int) $b['family_id'] : null, ['ref' => $b['ref'], 'child' => $k['first_name'], 'to' => (int) $c['id'], 'date' => $date]);
    flash($k['first_name'] . ' moved to ' . $c['name'] . ', first session ' . fdate($date) . '.');
    redirect('/bookings');
}

/** POST /bookings/children/{id}/remove — take one child off a booking (their fee is not charged). */
function bookings_child_remove(int $kid): void
{
    Auth::require();
    $k = Db::one('SELECT * FROM online_booking_children WHERE id = ?', [$kid]) ?? not_found();
    $b = bkops_booking((int) $k['booking_id']);
    $n = (int) Db::value('SELECT COUNT(*) FROM online_booking_children WHERE booking_id = ? AND removed = 0', [$b['id']]);
    if ($b['status'] !== 'held' || $n < 2) {
        flash($n < 2 ? 'That\'s the only child on the booking: cancel the booking instead.' : 'That booking can\'t be changed now.', 'bad');
        redirect('/bookings');
    }
    Db::run('UPDATE online_booking_children SET removed = 1 WHERE id = ?', [$kid]);
    flash($k['first_name'] . ' taken off the booking. Confirming will charge ' . money((float) $b['fee'] * ($n - 1)) . ' and release the rest.');
    redirect('/bookings');
}

/** POST /bookings/{id}/link — hold expired: email the parent a new payment link (valid 23 hours). */
function bookings_link(int $id): void
{
    Auth::require();
    $b = bkops_booking($id);
    if (!in_array($b['status'], ['expired', 'abandoned'], true)) {
        flash('That booking doesn\'t need a new payment link.', 'bad');
        redirect('/bookings');
    }
    try {
        $url = bk_checkout($b, 23 * 60);
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'bad');
        redirect('/bookings');
    }
    $first = explode(' ', trim($b['parent_name']))[0];
    $sent = bk_mail($b['email'], 'Reserve your place', "Hi $first,\n\nThe hold on your card for your Catalan Soccer booking has expired, so nothing was taken."
        . " To keep your child's place, please use this link to reserve it again (the " . money(bk_fee_total($b)) . " booking fee is held, not taken, until we confirm):\n\n$url\n\nThe link works for 23 hours.");
    flash($sent ? 'New payment link emailed to ' . $b['email'] . '.' : 'Couldn\'t send the email. Copy this link to the parent: ' . $url, $sent ? 'ok' : 'bad');
    redirect('/bookings');
}

/** POST /bookings/{id}/balance-done — the sales team has arranged the rest of the term fee. */
function bookings_balance_done(int $id): void
{
    Auth::require();
    $b = bkops_booking($id);
    Db::run('UPDATE online_bookings SET balance_done = 1, updated_at = NOW() WHERE id = ?', [$id]);
    audit('online_booking_balance_arranged', 'family', $b['family_id'] ? (int) $b['family_id'] : null, ['ref' => $b['ref']]);
    flash('Marked as arranged.');
    redirect('/bookings#confirmed');
}

/* ---------- Admin settings ---------- */

/** GET /admin/booking */
function admin_booking(): void
{
    Auth::requireAdmin();
    $classes = Db::all(
        "SELECT p.*, (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active') AS enrolled
           FROM programmes p WHERE p.archived = 0 AND p.type = 'class' AND p.status IN ('live','pending') AND p.name NOT LIKE '%holding credit%'
          ORDER BY p.status = 'live' DESC, p.name"
    );
    foreach ($classes as $i => $c) {
        $classes[$i]['label'] = bk_class_label($c);
        $classes[$i]['day'] = bk_day($c);
    }
    $key = bk_get('stripe_secret');
    render('admin/booking', ['title' => 'Online booking', 'classes' => $classes,
        'keyHint' => $key !== '' ? substr($key, 0, 8) . '…' . substr($key, -4) : '', 'whHint' => bk_get('stripe_webhook_secret') !== '', 'whLiveHint' => bk_get('stripe_webhook_secret_live') !== '',
        'groups' => bk_get('booking_groups'), 'fee' => bk_fee(), 'max' => bk_max(), 'from' => bk_get('booking_from', 'bookings@catalansoccer.com'),
        'notify' => bk_get('booking_notify'), 'webhook' => bk_base_url() . '/api/stripe', 'bookUrl' => bk_base_url() . '/book']);
}

/** POST /admin/booking */
function admin_booking_save(): void
{
    Auth::requireAdmin();
    $action = (string) input('action', 'settings');
    if ($action === 'test') {
        try {
            $acct = stripe_api('GET', 'balance');
            flash('Stripe is connected' . (str_starts_with(bk_get('stripe_secret'), 'sk_test') ? ' (TEST mode)' : ' (LIVE)') . '.');
        } catch (RuntimeException $ex) {
            flash($ex->getMessage(), 'bad');
        }
        redirect('/admin/booking');
    }
    if ($action === 'classes') {
        foreach ((array) ($_POST['p'] ?? []) as $pid => $v) {
            $cap = (int) ($v['capacity'] ?? 0);
            Db::run('UPDATE programmes SET online_booking = ?, capacity = ?, age_label = ?, public_note = ?, confirm_info = ? WHERE id = ? AND type = \'class\'', [
                empty($v['online']) ? 0 : 1, $cap > 0 ? min($cap, 99) : null,
                mb_substr(trim((string) ($v['age_label'] ?? '')), 0, 60) ?: null,
                mb_substr(trim((string) ($v['public_note'] ?? '')), 0, 255) ?: null,
                mb_substr(trim((string) ($v['confirm_info'] ?? '')), 0, 4000) ?: null,
                (int) $pid,
            ]);
        }
        audit('online_booking_classes_saved');
        flash('Classes saved.');
        redirect('/admin/booking#classes');
    }
    $sk = trim((string) input('stripe_secret', ''));
    if ($sk !== '') {
        if (!preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,}$/', $sk)) {
            flash('That doesn\'t look like a Stripe secret key (it starts sk_test_ or sk_live_).', 'bad');
            redirect('/admin/booking');
        }
        bk_set('stripe_secret', $sk);
    }
    $wh = trim((string) input('stripe_webhook_secret', ''));
    if ($wh !== '') {
        if (!str_starts_with($wh, 'whsec_')) {
            flash('The webhook signing secret starts whsec_.', 'bad');
            redirect('/admin/booking');
        }
        bk_set('stripe_webhook_secret', $wh);
    }
    $whl = trim((string) input('stripe_webhook_secret_live', ''));
    if ($whl !== '') {
        if (!str_starts_with($whl, 'whsec_')) {
            flash('The webhook signing secret starts whsec_.', 'bad');
            redirect('/admin/booking');
        }
        bk_set('stripe_webhook_secret_live', $whl);
    }
    if (input('clear_keys') === '1') {
        bk_set('stripe_secret', '');
        bk_set('stripe_webhook_secret', '');
        bk_set('stripe_webhook_secret_live', '');
    }
    $fee = parse_money(input('booking_fee', ''));
    if ($fee !== null && $fee >= 1 && $fee <= 100) {
        bk_set('booking_fee', number_format($fee, 2, '.', ''));
    }
    $max = (int) input('booking_max', 0);
    if ($max >= 1 && $max <= 40) {
        bk_set('booking_max', (string) $max);
    }
    foreach (['booking_from', 'booking_notify'] as $k) {
        $v = strtolower(trim((string) input($k, '')));
        if ($v === '' || filter_var($v, FILTER_VALIDATE_EMAIL)) {
            bk_set($k, $v);
        }
    }
    $groups = trim(str_replace("\r", '', (string) input('booking_groups', '')));
    if ($groups !== '') {
        bk_set('booking_groups', mb_substr($groups, 0, 2000));
    }
    audit('online_booking_settings_saved');
    flash('Settings saved.');
    redirect('/admin/booking');
}

/**
 * Checkout overview for /bookings (5 Nov 2026): how many parents started an online booking in the period, how many
 * paid (card hold taken), how many abandoned and where, and how many abandoned bookings the sales team won back.
 * Period: 7 / 30 days, this month, or all time, by when the booking was started.
 */
function bk_overview(string $period): array
{
    $from = match ($period) {
        '7' => date('Y-m-d H:i:s', strtotime('-7 days')),
        'month' => date('Y-m-01 00:00:00'),
        'all' => '2000-01-01 00:00:00',
        default => date('Y-m-d H:i:s', strtotime('-30 days')),
    };
    $paid = "(b.held_at IS NOT NULL OR b.status IN ('held','confirmed','expired'))";
    $r = Db::one(
        "SELECT COUNT(*) AS started,
            SUM($paid) AS paid,
            SUM(b.status = 'confirmed') AS confirmed,
            SUM(b.status = 'held') AS waiting,
            SUM(b.status = 'expired') AS expired,
            SUM(b.status = 'cancelled') AS cancelled,
            SUM(b.status = 'abandoned') AS abandoned,
            SUM(b.status = 'abandoned' AND b.stripe_session IS NOT NULL) AS abandoned_payment,
            SUM(b.status = 'abandoned' AND b.stripe_session IS NULL) AS abandoned_details,
            SUM(b.status IN ('details','checkout')) AS in_progress,
            COALESCE(SUM(b.captured), 0) AS fees_taken,
            SUM(b.status = 'abandoned' AND b.family_id IS NOT NULL AND EXISTS (
                SELECT 1 FROM sales s WHERE s.family_id = b.family_id AND s.outcome IN ('converted','trial') AND s.sale_date >= DATE(b.created_at))) AS recovered
         FROM online_bookings b WHERE b.created_at >= ?",
        [$from]
    ) ?? [];
    $r = array_map(fn($v) => is_numeric($v) ? 0 + $v : 0, $r);
    $r['rate'] = !empty($r['started']) ? round(100 * $r['paid'] / $r['started']) : null;
    $r['from'] = $from;
    return $r;
}
