<?php
declare(strict_types=1);

/*
 * "We've been trying to contact you" email (6 Nov 2026). For families with no phone number or a wrong one:
 * from the family's Comms record, staff send a pre-written email asking the parent to get back in touch
 * about football classes for their child. Replies go to inbox@catalansoccer.com, so the customer-email
 * scanner puts them back on the family. A note is logged on the family.
 *   POST /families/{id}/contact-email
 * Wording can be changed with the settings contact_email_subject / contact_email_text ({parent}, {child}).
 */

const CONTACT_EMAIL_SUBJECT = 'Football classes for {child}: can you get back in touch?';
const CONTACT_EMAIL_TEXT = "Hi {parent},\n\n"
    . "We've been trying to get in touch with you about football classes for {child}, but haven't been able to reach you by phone.\n\n"
    . "We'd love to have a chat about getting {child} started with us at Catalan Soccer. Could you reply to this email with the best number "
    . "and a good time to call you? Or you can call or WhatsApp us on 07378 342588.\n\n"
    . "We look forward to hearing from you.\n\n"
    . "Thanks,\nThe Catalan Soccer team";

/** [to, subject, body] for a family, or null if they have no valid email. */
function contact_email_for(array $family): ?array
{
    $to = '';
    foreach ([$family['email'] ?? '', $family['email2'] ?? ''] as $e) {
        $e = trim((string) $e);
        if (filter_var($e, FILTER_VALIDATE_EMAIL)) {
            $to = $e;
            break;
        }
    }
    if ($to === '') {
        return null;
    }
    // Children: new enquiries (Pending Player) first, up to two names
    $kids = array_values(array_filter(array_map(fn($r) => ucfirst(trim((string) $r['first_name'])), Db::all(
        "SELECT first_name FROM children WHERE family_id = ? AND first_name <> '' ORDER BY status = 'Pending Player' DESC, id DESC LIMIT 2",
        [(int) $family['id']]
    ))));
    $child = count($kids) === 2 ? $kids[0] . ' and ' . $kids[1] : ($kids[0] ?? '');
    $words = preg_split('/\s+/', trim((string) $family['name'])) ?: [];
    while ($words && preg_match('/^(mr|mrs|ms|miss|dr|mx)\.?$/i', $words[0])) {
        array_shift($words);
    }
    $first = ucfirst(mb_strtolower((string) ($words[0] ?? '')));
    if ($first === '' || str_contains($first, '@') || preg_match('/\d/', $first)) {
        $first = 'there';
    }
    $get = fn($k, $d) => function_exists('bk_get') ? (string) (bk_get($k, $d) ?: $d) : $d;
    $subject = $get('contact_email_subject', CONTACT_EMAIL_SUBJECT);
    $text = $get('contact_email_text', CONTACT_EMAIL_TEXT);
    if ($child === '') {
        // No child on the account yet
        $subject = str_replace(['Football classes for {child}', 'for {child}'], ['Football classes at Catalan Soccer', 'for your child'], $subject);
        $text = str_replace(['getting {child} started', 'for {child}'], ['getting your child started', 'for your child'], $text);
    }
    $map = ['{parent}' => $first, '{child}' => $child !== '' ? $child : 'your child'];
    return [$to, strtr($subject, $map), strtr($text, $map)];
}

/** Plain-text email from the bookings address, replies to the team inbox. */
function contact_email_send(string $to, string $subject, string $body): bool
{
    $from = function_exists('bk_get') ? (string) (bk_get('booking_from', 'bookings@catalansoccer.com') ?: 'bookings@catalansoccer.com') : 'bookings@catalansoccer.com';
    $reply = 'inbox@catalansoccer.com';
    $headers = "From: Catalan Soccer <$from>\r\nReply-To: Catalan Soccer <$reply>\r\nMIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64";
    $text = $body . "\n\n--\nCatalan Soccer\nRedcote Lane, Kirkstall, Leeds LS4 2AW\n07378 342588 · inbox@catalansoccer.com\n";
    $ok = ops_mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', chunk_split(base64_encode($text)), $headers, '-f' . $from);
    if (!$ok) {
        error_log("contact email: mail to $to failed");
    }
    return $ok;
}

/** POST /families/{id}/contact-email */
function families_contact_email(int $id): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $back = "/families/$id#comms";
    $m = contact_email_for($family);
    if (!$m) {
        flash('This family has no email address. Add one on their page first.', 'bad');
        redirect($back);
    }
    [$to, $subject, $body] = $m;
    // Don't send twice by accident (double tap) within 10 minutes
    $recent = Db::one("SELECT id FROM notes WHERE related_type = 'family' AND related_id = ? AND body LIKE 'Email sent (trying to contact you)%' AND created_at > NOW() - INTERVAL 10 MINUTE", [$id]);
    if ($recent) {
        flash('That email was already sent to ' . $to . ' in the last few minutes.', 'warn');
        redirect($back);
    }
    if (!contact_email_send($to, $subject, $body)) {
        flash('The email could not be sent.', 'bad');
        redirect($back);
    }
    Db::insert('notes', ['related_type' => 'family', 'related_id' => $id, 'user_id' => Auth::id(),
        'body' => 'Email sent (trying to contact you) to ' . $to . ': "' . $subject . '"']);
    audit('contact_email_sent', 'family', $id, ['to' => $to]);
    flash('Email sent to ' . $to . '. Their reply will come into inbox@ and show on this account.');
    redirect($back);
}
