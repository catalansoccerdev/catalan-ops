<?php
declare(strict_types=1);

function mc_mail(string $to, string $subject, string $body, ?string $replyTo = null): bool
{
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $from = (string)mc_cfg('mail_from');
    $fromName = (string)mc_cfg('mail_from_name');
    $headers = [
        'From: ' . mb_encode_mimeheader($fromName, 'UTF-8') . ' <' . $from . '>',
        'Reply-To: ' . ($replyTo ?: $from),
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    if (mc_cfg('mail_log')) {
        // Testing only: write the email to a file instead of sending it.
        file_put_contents((string)mc_cfg('mail_log'), "To: $to\nSubject: $subject\n\n$body\n" . str_repeat('-', 60) . "\n", FILE_APPEND);
        return true;
    }
    if (mc_cfg('mail_disabled')) {
        return true;
    }
    return @mail($to, mb_encode_mimeheader($subject, 'UTF-8'), $body, implode("\r\n", $headers), '-f' . $from);
}

/** The reminder staff can send from Unfinished checkouts: their cards, the total and a link straight to payment. */
function mc_send_reminder(array $order, array $settings): bool
{
    $lines = [];
    foreach ($order['items'] as $it) {
        $lines[] = '  ' . mc_label($it['card_name'], $it['card_subtitle'] ?? '') . ' x' . $it['qty'];
    }
    $first = explode(' ', trim($order['parent_name']))[0] ?: 'there';
    $child = trim($order['child_name']);
    $childFirst = explode(' ', $child)[0] ?: $child;
    $deadline = trim((string)$settings['deadline_label']) !== ''
        ? 'Orders close on ' . trim((string)$settings['deadline_label']) . ', so we can send every card to print in time.'
        : 'Once it’s paid, the cards go to print and we hand them out at class.';

    $body = "Hi $first,\n\nYou started a Mega Card order for $child, but the payment didn't go through, so nothing has been taken.\n\n"
        . "We've kept the cards you picked:\n" . implode("\n", $lines) . "\n\nTotal: " . mc_money((int)$order['total_pence']) . "\n\n"
        . "To finish your order, use this link. It takes you straight to the secure payment page:\n" . mc_pay_link($order) . "\n\n"
        . $deadline . "\n\n"
        . "If you've changed your mind, you don't need to do anything. If you think you've already paid, just reply to this email and we'll check.\n\n"
        . "Catalan Soccer\n07378 342588";
    return mc_mail($order['email'], "Finish your Mega Card order for $childFirst", $body, $settings['notify_email']);
}

/** Confirmation to the parent and an alert to the office, sent once when an order is paid. */
function mc_send_paid_emails(?array $order, array $settings): void
{
    if (!$order) {
        return;
    }
    $lines = [];
    foreach ($order['items'] as $it) {
        $lines[] = '  ' . mc_label($it['card_name'], $it['card_subtitle'] ?? '') . ' x' . $it['qty'];
    }
    $cards = implode("\n", $lines);
    $giveTo = $order['handover'] === 'parent' ? 'to you at pick-up, so it stays a surprise' : 'to ' . $order['child_name'] . ' at the end of class';
    $first = explode(' ', trim($order['parent_name']))[0] ?: 'there';

    $parent = "Hi $first,\n\nThanks for your Mega Card order. Payment has gone through and the cards are going to print.\n\n"
        . "Order: {$order['ref']}\nFor: {$order['child_name']}" . ($order['class_text'] ? " ({$order['class_text']})" : '') . "\n\n"
        . "Cards:\n$cards\n\nTotal paid: " . mc_money((int)$order['total_pence']) . "\n\n"
        . $settings['collection_text'] . " We'll hand them $giveTo.\n\n"
        . "Any questions, reply to this email or call/WhatsApp 07378 342588.\n\nCatalan Soccer";
    mc_mail($order['email'], 'Your Mega Card order ' . $order['ref'], $parent);

    $office = "New paid Mega Card order {$order['ref']}\n\n"
        . "Parent: {$order['parent_name']} ({$order['email']}" . ($order['phone'] ? ", {$order['phone']}" : '') . ")\n"
        . "Child: {$order['child_name']}\nClass: " . ($order['class_text'] ?: 'not given') . "\n"
        . 'Give to: ' . ($order['handover'] === 'parent' ? 'parent at pick-up (surprise)' : 'child') . "\n\n"
        . "Cards ({$order['card_count']}):\n$cards\n\nTotal: " . mc_money((int)$order['total_pence']) . "\n";
    mc_mail($settings['notify_email'], 'Mega Card order ' . $order['ref'] . ': ' . $order['card_count'] . ' card' . ((int)$order['card_count'] === 1 ? '' : 's'), $office, $order['email']);
}
