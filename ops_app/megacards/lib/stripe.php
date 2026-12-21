<?php
declare(strict_types=1);

/* Stripe Checkout through Stripe's API, with no library. The secret key is read from a file
 * outside the web root (config: stripe_secret_file) or the MC_STRIPE_SECRET environment variable. */

function mc_stripe_secret(): string
{
    $env = getenv('MC_STRIPE_SECRET');
    if (is_string($env) && trim($env) !== '') {
        return trim($env);
    }
    $f = (string)mc_cfg('stripe_secret_file');
    if ($f !== '' && is_readable($f)) {
        return trim((string)file_get_contents($f));
    }
    return '';
}

/** 'live', 'test' or 'none'. */
function mc_stripe_mode(): string
{
    $k = mc_stripe_secret();
    if ($k === '') {
        return 'none';
    }
    return (str_starts_with($k, 'sk_test_') || str_starts_with($k, 'rk_test_')) ? 'test' : 'live';
}

function mc_stripe_call(string $method, string $path, array $params = []): array
{
    $url = rtrim((string)(mc_cfg('stripe_api_base') ?: 'https://api.stripe.com/v1'), '/') . '/' . ltrim($path, '/');
    if ($method === 'GET' && $params) {
        $url .= '?' . http_build_query($params);
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => mc_stripe_secret() . ':',
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    }
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        throw new RuntimeException('Could not reach Stripe: ' . $err);
    }
    $data = json_decode((string)$body, true);
    if ($code >= 400 || !is_array($data)) {
        throw new RuntimeException('Stripe said: ' . (is_array($data) ? ($data['error']['message'] ?? 'HTTP ' . $code) : 'HTTP ' . $code));
    }
    return $data;
}

function mc_shop_base(): string
{
    return rtrim((string)mc_cfg('shop_url'), '/') . '/';
}

function mc_stripe_checkout_params(array $order): array
{
    $base = mc_shop_base();
    $key = mc_order_key($order);
    $p = [
        'mode' => 'payment',
        'customer_email' => $order['email'],
        'client_reference_id' => $order['ref'],
        'metadata[order_ref]' => $order['ref'],
        'metadata[child]' => $order['child_name'],
        'payment_intent_data[description]' => 'Catalan Mega Cards ' . $order['ref'],
        'payment_intent_data[metadata][order_ref]' => $order['ref'],
        'success_url' => $base . '?thanks=' . rawurlencode($order['ref']) . '&k=' . $key . '&session_id={CHECKOUT_SESSION_ID}',
        'cancel_url' => $base . '?cancelled=' . rawurlencode($order['ref']) . '&k=' . $key . '#order',
    ];
    foreach (array_values($order['items']) as $i => $it) {
        $p["line_items[$i][quantity]"] = (int)$it['qty'];
        $p["line_items[$i][price_data][currency]"] = 'gbp';
        $p["line_items[$i][price_data][unit_amount]"] = (int)$it['unit_price_pence'];
        $p["line_items[$i][price_data][product_data][name]"] = 'Mega Card: ' . mc_label($it['card_name'], $it['card_subtitle'] ?? '');
    }
    return $p;
}

/** Starts Stripe Checkout for the order and returns the URL to send the parent to. */
function mc_stripe_create_checkout(PDO $db, array $order): string
{
    $s = mc_stripe_call('POST', 'checkout/sessions', mc_stripe_checkout_params($order));
    $db->prepare('UPDATE mega_card_orders SET stripe_session_id = ? WHERE id = ?')->execute([$s['id'], $order['id']]);
    return (string)$s['url'];
}

/**
 * Asks Stripe whether the order's checkout was paid, and marks the order paid if so (emails go out
 * the first time). Returns 'paid', 'unpaid' or 'no-session'.
 */
function mc_stripe_sync(PDO $db, array $order, ?string $sessionId = null): string
{
    $sessionId = $sessionId ?: ($order['stripe_session_id'] ?? '');
    if (!$sessionId || mc_stripe_mode() === 'none') {
        return 'no-session';
    }
    $s = mc_stripe_call('GET', 'checkout/sessions/' . rawurlencode($sessionId));
    if (($s['client_reference_id'] ?? '') !== $order['ref']) {
        return 'unpaid';
    }
    if (($s['payment_status'] ?? '') === 'paid' && (int)($s['amount_total'] ?? 0) >= (int)$order['total_pence']) {
        if (in_array($order['status'], ['awaiting_payment', 'cancelled'], true)) {
            if (mc_mark_paid($db, $order, is_string($s['payment_intent'] ?? null) ? $s['payment_intent'] : null)) {
                mc_send_paid_emails(mc_order($db, (int)$order['id']), mc_settings($db));
            }
        }
        return 'paid';
    }
    return 'unpaid';
}

/** Closes an old checkout page so a parent can't pay twice for one order. Already closed or paid: nothing to do. */
function mc_stripe_expire(string $sessionId): void
{
    if ($sessionId === '' || mc_stripe_mode() === 'none') {
        return;
    }
    try {
        mc_stripe_call('POST', 'checkout/sessions/' . rawurlencode($sessionId) . '/expire');
    } catch (Throwable $ex) {
        // Stripe refuses once a session has expired or completed, which is fine here.
    }
}

/**
 * Asks Stripe about every unfinished attempt, so anyone who paid but closed the window before
 * coming back is marked paid (and gets their confirmation). Returns [checked, now paid, could not check].
 */
function mc_stripe_check_unfinished(PDO $db): array
{
    $checked = 0;
    $paid = 0;
    $failed = 0;
    foreach (mc_unfinished($db) as $family) {
        foreach ($family['attempt_ids'] as $id) {
            $order = mc_order($db, (int)$id);
            if (!$order || empty($order['stripe_session_id'])) {
                continue;
            }
            $checked++;
            try {
                if (mc_stripe_sync($db, $order) === 'paid') {
                    $paid++;
                    break;
                }
            } catch (RuntimeException $ex) {
                $failed++;
                error_log('[megacards] Stripe check failed for ' . $order['ref'] . ': ' . $ex->getMessage());
            }
        }
    }
    return [$checked, $paid, $failed];
}

/** A Stripe Payment Link with the order reference and email added, for when no secret key is set. */
function mc_payment_link_url(string $link, array $order): string
{
    $sep = str_contains($link, '?') ? '&' : '?';
    return $link . $sep . http_build_query(['client_reference_id' => $order['ref'], 'prefilled_email' => $order['email']]);
}
