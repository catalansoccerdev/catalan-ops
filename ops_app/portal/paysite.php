<?php
/**
 * Paying one-off invoices (1-1s, kit …) in the parent account (21 Dec 2026). The rules live in pay.php.
 * The Payments tab shows a "To pay" card with a Pay button per invoice, which goes to Stripe; coming back records it.
 */

require_once PA_APP . '/pay.php';

/** The family's payable invoices for the Payments tab, or [] (switched off, or anything goes wrong). */
function pa_pay_items(array $family): array
{
    try {
        $db = pa_db();
        if (!ppay_enabled($db, (int) $family['id'])) {
            return [];
        }
        return ppay_items($db, (int) $family['id']);
    } catch (Throwable $ex) {
        error_log('parent account pay: ' . $ex->getMessage());
        return [];
    }
}

/** POST /pay/{invoice id}: off to Stripe. */
function pa_post_pay(int $invoiceId): void
{
    pa_check_csrf();
    $f = pa_require_family();
    $db = pa_db();
    if (!ppay_enabled($db, (int) $f['id'])) {
        pa_redirect('/');
    }
    try {
        $email = (string) pa_val('SELECT email FROM families WHERE id = ?', [(int) $f['id']]);
        $url = ppay_checkout($db, (int) $f['id'], $invoiceId, $email, PA_SITE);
    } catch (Throwable $ex) {
        error_log('parent account pay checkout: ' . $ex->getMessage());
        pa_render('message', ['title' => 'Payment', 'tab' => 'pay', 'heading' => 'We couldn’t start the payment',
            'text' => 'Sorry, that didn’t work. It may already be paid, or the card page couldn’t open. Please try again in a minute, or call us on 07378 342588.', 'back' => '/']);
        return;
    }
    header('Location: ' . $url, true, 303);
    exit;
}

/** GET /pay/done/{ref}: back from Stripe. */
function pa_page_pay_done(string $ref): void
{
    $f = pa_require_family();
    $db = pa_db();
    $o = ppay_order($db, $ref);
    if (!$o || (int) $o['family_id'] !== (int) $f['id']) {
        pa_not_found();
        return;
    }
    if ($o['status'] !== 'paid' && (string) $o['stripe_session'] !== '') {
        try {
            ppay_settle_session($db, pcamp_stripe($db, 'GET', 'checkout/sessions/' . rawurlencode((string) $o['stripe_session'])));
        } catch (Throwable $ex) {
            error_log('parent account pay done: ' . $ex->getMessage());
        }
        $o = ppay_order($db, $ref);
    }
    if ($o['status'] === 'paid') {
        pa_render('message', ['title' => 'Paid', 'tab' => 'pay', 'heading' => 'Thank you, that’s paid',
            'text' => ppay_money((float) $o['amount']) . ' paid by card. Stripe emails you a receipt, and it’s on your account now.', 'back' => '/']);
        return;
    }
    pa_render('message', ['title' => 'Checking your payment', 'tab' => 'pay', 'heading' => 'We’re checking your payment',
        'text' => 'This usually takes a few seconds. Refresh this page in a moment. If you didn’t finish paying, go back to Payments and try again.', 'back' => '/']);
}
