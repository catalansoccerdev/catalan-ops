<?php
declare(strict_types=1);

/*
 * Proof of payment (3 Nov 2026). From a family's account, staff email the parent a PDF for a class invoice
 * or for a camp week (for childcare vouchers, Tax-Free Childcare or an employer). A copy goes to the team
 * inbox (the Online booking notify address) and a note is logged on the family.
 *   POST /invoices/{id}/email            email an invoice / receipt PDF
 *   GET  /families/{id}/camp-receipt     camp week PDF (?week=Monday's date, &view=1 to preview)
 *   POST /families/{id}/camp-receipt     email it
 */

/** The address proof of payment goes to: main email, else the second one. */
function proof_to(array $family): string
{
    foreach ([$family['email'] ?? '', $family['email2'] ?? ''] as $e) {
        $e = trim((string) $e);
        if (filter_var($e, FILTER_VALIDATE_EMAIL)) {
            return $e;
        }
    }
    return '';
}

/** Send a plain-text email with one PDF attached. */
function mail_with_pdf(string $to, string $subject, string $body, string $filename, string $pdf): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $from = bk_get('booking_from', 'bookings@catalansoccer.com');
    $b = 'cs' . bin2hex(random_bytes(12));
    $filename = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename);
    $headers = "From: Catalan Soccer <$from>\r\nReply-To: $from\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$b\"";
    $text = $body . "\n\nCatalan Soccer\nRedcote Lane, Kirkstall, Leeds LS4 2AW\n07378 342588\n";
    $msg = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text))
        . "--$b\r\nContent-Type: application/pdf; name=\"$filename\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$filename\"\r\n\r\n"
        . chunk_split(base64_encode($pdf))
        . "--$b--\r\n";
    $ok = ops_mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $msg, $headers, '-f' . $from);
    if (!$ok) {
        error_log("proof of payment: mail to $to failed ($subject)");
    }
    return $ok;
}

/** Email the parent, copy the team, log a note. Returns the flash message. */
function proof_send(array $family, string $subject, string $body, string $filename, string $pdf, string $what): array
{
    $to = proof_to($family);
    if ($to === '') {
        return ['This family has no email address. Add one on their page first.', 'bad'];
    }
    if (!mail_with_pdf($to, $subject, $body, $filename, $pdf)) {
        return ['The email could not be sent.', 'bad'];
    }
    $team = bk_get('booking_notify', 'inbox@catalansoccer.com');
    $who = (string) Db::value('SELECT name FROM users WHERE id = ?', [Auth::id()]) ?: 'Ops';
    if ($team !== '' && strcasecmp($team, $to) !== 0) {
        mail_with_pdf($team, 'Copy: ' . $subject . ' (' . $family['name'] . ')', "Sent to $to by $who:\n\n" . $body, $filename, $pdf);
    }
    Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $family['id'], 'user_id' => Auth::id(),
        'body' => $what . ' emailed to ' . $to . '.']);
    audit('proof_of_payment_sent', 'family', (int) $family['id'], ['to' => $to, 'what' => $what]);
    return [$what . ' emailed to ' . $to . ($team !== '' && strcasecmp($team, $to) !== 0 ? ' (copy to ' . $team . ')' : '') . '.', 'ok'];
}

function proof_back(string $default): string
{
    $b = (string) input('back', '');
    return ($b !== '' && $b[0] === '/' && !str_starts_with($b, '//')) ? $b : $default;
}

function proof_first_name(array $family): string
{
    return explode(' ', trim((string) $family['name']))[0] ?: 'there';
}

/** POST /invoices/{id}/email */
function invoices_email(int $id): void
{
    Auth::require();
    $inv = invoice_or_404($id);
    $back = proof_back('/invoices/' . $id);
    $family = $inv['family_id'] ? Db::one('SELECT * FROM families WHERE id = ?', [$inv['family_id']]) : null;
    if (!$family) {
        flash('This invoice is not linked to a family.', 'bad');
        redirect($back);
    }
    if ($inv['status'] === 'void') {
        flash('This invoice is void, so it was not sent.', 'bad');
        redirect($back);
    }
    $doc = invoice_pdf_build($id);
    $kind = $doc['paid'] ? 'receipt' : 'invoice';
    $title = $inv['programme'] ?: ($inv['description'] ?: 'Catalan Soccer');
    $body = 'Hi ' . proof_first_name($family) . ",\n\nPlease find attached your $kind " . invoice_number($inv) . " for $title.\n\n"
        . 'Total: ' . money($inv['total']) . "\nPaid: " . money($inv['paid_amount']) . "\n"
        . ($doc['owed'] > 0.005 ? 'Left to pay: ' . money($doc['owed']) . "\n" : "Paid in full. Thank you!\n")
        . "\nCatalan Soccer is Ofsted registered" . (($u = business_details()['ofsted_urn'] ?? '') ? " (URN $u)" : '') . '. '
        . "If you need anything else for childcare vouchers, Tax-Free Childcare or your employer, just reply to this email or call us on 07378 342588.";
    [$msg, $type] = proof_send($family, 'Your Catalan Soccer ' . $kind . ' ' . invoice_number($inv), $body, $doc['name'], $doc['bytes'],
        ucfirst($kind) . ' ' . invoice_number($inv) . ' (' . $title . ')');
    flash($msg, $type);
    redirect($back);
}

/** The family's camp weeks (most recent first): Monday, days, camp title. */
function proof_camp_weeks(int $fid, int $limit = 8): array
{
    $rows = Db::all(
        "SELECT DATE_SUB(b.day, INTERVAL WEEKDAY(b.day) DAY) AS wk, COUNT(*) AS days, MIN(b.day) AS first_day, MAX(b.day) AS last_day, SUM(b.paid) AS paid
         FROM camp_bookings b WHERE b.family_id = ? AND b.cancelled = 0 GROUP BY wk ORDER BY wk DESC LIMIT " . (int) $limit,
        [$fid]
    );
    foreach ($rows as $i => $r) {
        $c = camp_for_day((string) $r['first_day']);
        $rows[$i]['camp'] = $c ? (string) $c['title'] : 'Holiday camp';
    }
    return $rows;
}

/** Camp days in one week for a family, priced the same way as the camp account. */
function proof_camp_days(int $fid, string $wk): array
{
    $rows = Db::all(
        "SELECT b.*, c.first_name, c.last_name, c.camp_member, c.id AS cid FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
         WHERE b.family_id = ? AND b.cancelled = 0 AND b.day BETWEEN ? AND DATE_ADD(?, INTERVAL 6 DAY) ORDER BY b.day, c.first_name",
        [$fid, $wk, $wk]
    );
    $member = [];
    foreach ($rows as $i => $b) {
        $cid = (int) $b['cid'];
        $member[$cid] ??= $cid ? camp_is_member(['id' => $cid, 'camp_member' => $b['camp_member']]) : false;
        $fw = $cid ? camp_full_week($cid, $b['day']) : false;
        $cash = (float) $b['paid'] > 0 && ($b['pay_method'] ?? '') === 'cash';
        $rows[$i]['price'] = camp_booking_price($b, $member[$cid], $cash ? 'cash' : 'card', $fw);
        if (!camp_pay_applies((string) $b['day']) && (float) $b['paid'] < $rows[$i]['price'] - 0.004) {
            // 29 Dec 2026 (Matt): camps before December were paid in the old system, so the receipt shows them paid
            $rows[$i]['paid'] = $rows[$i]['price'];
            $rows[$i]['pay_method'] = 'old system';
            $rows[$i]['paid_when'] = null;
        }
    }
    return $rows;
}

function proof_join(array $names): string
{
    $names = array_values(array_unique(array_filter($names)));
    if (count($names) < 2) {
        return $names[0] ?? '';
    }
    return implode(', ', array_slice($names, 0, -1)) . ' and ' . end($names);
}

/** Build the camp week PDF. Returns name, bytes, totals and the camp title. */
function camp_receipt_build(array $family, string $wk): ?array
{
    $days = proof_camp_days((int) $family['id'], $wk);
    if (!$days) {
        return null;
    }
    $camp = camp_for_day((string) $days[0]['day']);
    $campTitle = $camp ? (string) $camp['title'] : 'Holiday camp';
    $biz = business_details();
    $charged = 0.0; $paid = 0.0;
    foreach ($days as $d) {
        $charged += (float) $d['price'];
        $paid += (float) $d['paid'];
    }
    $charged = round($charged, 2); $paid = round($paid, 2);
    $owed = max(0, round($charged - $paid, 2));
    $full = $owed < 0.005;
    $docTitle = $full ? 'RECEIPT' : 'CAMP STATEMENT';
    $number = 'CAMP-' . (int) $family['id'] . '-' . date('ymd', strtotime($wk));

    $ink = [17, 24, 39]; $muted = [107, 114, 128]; $brand = [20, 50, 92]; $line = [209, 213, 219];
    $green = [18, 122, 62]; $red = [180, 35, 24]; $amber = [154, 103, 0];
    $L = 50.0; $R = Pdf::W - 50;
    $pdf = new Pdf();
    $pdf->addPage();
    $pdf->rect(0, 0, Pdf::W, 8, $brand);
    $pdf->text($L, 62, $biz['name'], 22, true, $brand);
    $y = 80;
    foreach (array_filter([$biz['legal_name'] ?? '', $biz['address'], $biz['email'] . ($biz['phone'] ? '  ·  ' . $biz['phone'] : ''), $biz['website']]) as $l) {
        $pdf->text($L, $y, $l, 9.5, false, $muted);
        $y += 13;
    }
    if ($biz['ofsted_urn']) {
        $pdf->text($L, $y, 'Ofsted registered · URN ' . $biz['ofsted_urn'], 9.5, false, $muted);
        $y += 13;
    }
    $pdf->text($R, 62, $docTitle, 20, true, $ink, 'R');
    $pdf->text($R, 82, 'No. ' . $number, 10, false, $muted, 'R');
    $pdf->text($R, 96, 'Issued ' . date('j M Y'), 10, false, $muted, 'R');

    $y = max($y, 124) + 18;
    $pdf->line($L, $y, $R, $y, $line);
    $y += 22;
    $pdf->text($L, $y, $full ? 'RECEIVED FROM' : 'ACCOUNT', 8.5, true, $muted);
    $y += 15;
    $pdf->text($L, $y, (string) $family['name'], 11.5, true, $ink);
    $y += 15;
    foreach (array_filter([$family['address1'] ?? '', $family['address2'] ?? '', trim(($family['city'] ?? '') . ' ' . ($family['postcode'] ?? '')), proof_to($family)]) as $l) {
        $pdf->text($L, $y, (string) $l, 10, false, $ink);
        $y += 13.5;
    }
    $stamp = $full ? ['PAID IN FULL', $green] : ($paid > 0.004 ? ['PART PAID', $amber] : ['PAYMENT DUE', $red]);
    $sw = Pdf::width($stamp[0], 12, true) + 24;
    $pdf->rect($R - $sw, $y - 50, $sw, 26, [255, 255, 255], $stamp[1]);
    $pdf->text($R - $sw / 2, $y - 32.5, $stamp[0], 12, true, $stamp[1], 'C');

    $y += 16;
    $pdf->text($L, $y, $campTitle . ' · week of ' . date('j M Y', strtotime($wk)), 12, true, $ink);
    $y += 16;
    $pdf->rect($L, $y, $R - $L, 24, [243, 244, 246]);
    $pdf->text($L + 10, $y + 16, 'DATE', 8.5, true, $muted);
    $pdf->text($L + 110, $y + 16, 'CHILD', 8.5, true, $muted);
    $pdf->text($L + 250, $y + 16, 'HOURS', 8.5, true, $muted);
    $pdf->text($R - 90, $y + 16, 'CHARGED', 8.5, true, $muted, 'R');
    $pdf->text($R - 10, $y + 16, 'PAID', 8.5, true, $muted, 'R');
    $y += 24;
    foreach ($days as $d) {
        if ($y > Pdf::H - 150) {
            $pdf->addPage();
            $y = 60;
        }
        $y += 18;
        $child = trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? '')) ?: 'Child';
        $hours = ($d['addon_am'] ? '9am' : '10am') . ' to ' . ($d['addon_pm'] ? '5pm' : '3pm');
        $pdf->text($L + 10, $y, date('D j M Y', strtotime($d['day'])), 10, false, $ink);
        $pdf->text($L + 110, $y, mb_strimwidth($child, 0, 26, '…'), 10, false, $ink);
        $pdf->text($L + 250, $y, $hours . (!empty($d['absent']) ? ' (absent)' : ''), 10, false, $ink);
        $pdf->text($R - 90, $y, money($d['price']), 10, false, $ink, 'R');
        $pdf->text($R - 10, $y, money($d['paid']), 10, false, $ink, 'R');
        $pdf->line($L, $y + 6, $R, $y + 6, [235, 237, 240], 0.5);
    }

    $y += 30;
    $tx = $R - 200;
    foreach ([['Charged', money($charged)], ['Paid', money($paid)]] as [$k, $v]) {
        $pdf->text($tx, $y, $k, 10.5, false, $muted);
        $pdf->text($R - 10, $y, $v, 10.5, false, $ink, 'R');
        $y += 18;
    }
    $pdf->line($tx, $y - 8, $R, $y - 8, $line);
    $y += 8;
    $pdf->text($tx, $y, 'Balance due', 12, true, $ink);
    $pdf->text($R - 10, $y, money($owed), 12, true, $owed > 0 ? $red : $green, 'R');

    // How it was paid
    $how = [];
    foreach ($days as $d) {
        if ((float) $d['paid'] > 0.004) {
            $k = ($d['paid_when'] ? date('j M Y', is_numeric($d['paid_when']) ? (int) $d['paid_when'] : strtotime((string) $d['paid_when'])) : '') . '|' . (method_label(strtoupper((string) $d['pay_method'])) ?: ucfirst((string) $d['pay_method']) ?: 'Payment');
            $how[$k] = ($how[$k] ?? 0) + (float) $d['paid'];
        }
    }
    if ($how) {
        $y += 34;
        $pdf->text($L, $y, 'PAYMENTS RECEIVED', 8.5, true, $muted);
        $y += 8;
        foreach ($how as $k => $a) {
            [$dt, $m] = explode('|', $k, 2);
            $y += 17;
            $pdf->text($L + 10, $y, $dt ?: '—', 10, false, $ink);
            $pdf->text($L + 130, $y, $m, 10, false, $ink);
            $pdf->text($R - 10, $y, money($a), 10, false, $ink, 'R');
            $pdf->line($L, $y + 6, $R, $y + 6, [235, 237, 240], 0.5);
        }
    }

    // Childcare confirmation
    $attended = array_filter($days, fn($d) => empty($d['absent']) && $d['day'] <= date('Y-m-d'));
    $future = array_filter($days, fn($d) => $d['day'] > date('Y-m-d'));
    $parts = [];
    if ($attended) {
        $parts[] = 'This confirms that ' . proof_join(array_map(fn($d) => trim((string) $d['first_name']), $attended)) . ' attended '
            . $campTitle . ' on ' . proof_join(array_unique(array_map(fn($d) => date('D j M', strtotime($d['day'])), $attended))) . ' ' . date('Y', strtotime($wk)) . '.';
    }
    if ($future) {
        $parts[] = ($attended ? 'Also booked: ' : 'This confirms that ' . proof_join(array_map(fn($d) => trim((string) $d['first_name']), $future)) . ' ' . (count(array_unique(array_column($future, 'child_id'))) > 1 ? 'are' : 'is') . ' booked on ' . $campTitle . ' for ')
            . proof_join(array_unique(array_map(fn($d) => date('D j M', strtotime($d['day'])), $future))) . ' ' . date('Y', strtotime($wk)) . '.';
    }
    if ($parts) {
        $msg = implode(' ', $parts) . ' ' . $biz['name'] . ' is an Ofsted registered childcare provider' . ($biz['ofsted_urn'] ? ' (URN ' . $biz['ofsted_urn'] . ')' : '')
            . ', based at Redcote Lane, Kirkstall, Leeds LS4 2AW.';
        $y += 42;
        if ($y > Pdf::H - 140) {
            $pdf->addPage();
            $y = 80;
        }
        $h = count(Pdf::wrap($msg, $R - $L - 30, 10)) * 13.5 + 22;
        $pdf->rect($L, $y - 14, $R - $L, $h, [240, 246, 252]);
        $pdf->para($L + 15, $y + 2, $msg, $R - $L - 30, 10, false, $ink);
    }

    $fy = Pdf::H - 50;
    $pdf->line($L, $fy - 16, $R, $fy - 16, $line);
    $pdf->text(Pdf::W / 2, $fy, 'Thank you for choosing ' . $biz['name'] . '.' . ($biz['ofsted_urn'] ? ' Ofsted URN ' . $biz['ofsted_urn'] . '.' : ''), 9, false, $muted, 'C');
    $pdf->text(Pdf::W / 2, $fy + 13, $number . ' · generated ' . date('j M Y'), 8, false, [156, 163, 175], 'C');

    $name = preg_replace('/[^A-Za-z0-9-]+/', '-', $biz['name']) . '-' . ($full ? 'Camp-Receipt' : 'Camp-Statement') . '-' . date('Y-m-d', strtotime($wk)) . '.pdf';
    return ['name' => $name, 'bytes' => $pdf->output($biz['name'] . ' ' . $campTitle . ' ' . $number), 'charged' => $charged, 'paid' => $paid,
        'owed' => $owed, 'full' => $full, 'camp' => $campTitle, 'number' => $number];
}

function proof_week_input(): string
{
    $wk = (string) input('week', '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $wk) || !strtotime($wk)) {
        return '';
    }
    return date('Y-m-d', strtotime($wk . ' -' . ((int) date('N', strtotime($wk)) - 1) . ' days'));
}

/** GET /families/{id}/camp-receipt */
function families_camp_receipt(int $id): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $wk = proof_week_input();
    $doc = $wk !== '' ? camp_receipt_build($family, $wk) : null;
    if (!$doc) {
        flash('No camp days that week.', 'bad');
        redirect('/families/' . $id . '/camps');
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (input('view') === '1' ? 'inline' : 'attachment') . '; filename="' . $doc['name'] . '"');
    header('Content-Length: ' . strlen($doc['bytes']));
    header('Cache-Control: private, no-store');
    echo $doc['bytes'];
    exit;
}

/** POST /families/{id}/camp-receipt */
function families_camp_receipt_email(int $id): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $back = proof_back('/families/' . $id . '/camps');
    $wk = proof_week_input();
    $doc = $wk !== '' ? camp_receipt_build($family, $wk) : null;
    if (!$doc) {
        flash('No camp days that week.', 'bad');
        redirect($back);
    }
    $label = $doc['camp'] . ' (week of ' . date('j M Y', strtotime($wk)) . ')';
    $body = 'Hi ' . proof_first_name($family) . ",\n\nPlease find attached your " . ($doc['full'] ? 'receipt' : 'statement') . " for $label.\n\n"
        . 'Charged: ' . money($doc['charged']) . "\nPaid: " . money($doc['paid']) . "\n"
        . ($doc['owed'] > 0.005 ? 'Left to pay: ' . money($doc['owed']) . "\n" : "Paid in full. Thank you!\n")
        . "\nIt shows the dates and hours your child was at camp and confirms we are Ofsted registered"
        . (($u = business_details()['ofsted_urn'] ?? '') ? " (URN $u)" : '') . ", for childcare vouchers, Tax-Free Childcare or your employer.\n"
        . "If you need anything else, just reply to this email or call us on 07378 342588.";
    [$msg, $type] = proof_send($family, 'Your Catalan Soccer camp ' . ($doc['full'] ? 'receipt' : 'statement') . ': ' . $doc['camp'], $body, $doc['name'], $doc['bytes'],
        'Camp ' . ($doc['full'] ? 'receipt' : 'statement') . ' for ' . $label);
    flash($msg, $type);
    redirect($back);
}
