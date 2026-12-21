<?php
declare(strict_types=1);

/*
 * Coach invoices (29 Oct 2026): a freelance coach signed in to My shifts can create a PDF invoice
 * for a calendar month from their rota sessions and extra payments, to send to the office.
 * Creating it also records the amount against the month in Coach invoices so the office check matches.
 * Address and payment details typed on the form go on the PDF only; they aren't saved.
 */

function coach_invoice_number(array $me, string $month): string
{
    $ini = '';
    foreach (preg_split('/\s+/', trim((string) $me['name'])) as $part) {
        $ini .= strtoupper(mb_substr(preg_replace('/[^A-Za-z]/', '', $part), 0, 1));
    }
    return 'CSC-' . ($ini ?: 'C') . (int) $me['id'] . '-' . str_replace('-', '', $month);
}

/** Sessions (planned, on published weeks) and extras for a coach's month. */
function coach_invoice_lines(int $staffId, string $month): array
{
    $from = "$month-01";
    $to = date('Y-m-t', strtotime($from));
    $shifts = Db::all(
        "SELECT r.*, p.name AS class_name FROM rota_shifts r LEFT JOIN programmes p ON p.id = r.programme_id
         LEFT JOIN rota_weeks w ON w.week_start = r.week_start
         WHERE r.staff_id = ? AND r.shift_date BETWEEN ? AND ? AND r.status = 'planned' AND (w.status IS NULL OR w.status <> 'draft')
         ORDER BY r.shift_date, r.start_time",
        [$staffId, $from, $to]
    );
    $extras = function_exists('staff_extras_between') ? array_reverse(staff_extras_between($staffId, $from, $to)) : [];
    return [$shifts, $extras];
}

/** POST /coach/me/invoice — download the PDF. */
function coach_invoice_pdf(): void
{
    sesscat_coach_require();
    rotaplus_tables();
    $me = coach_me();
    if (!$me) {
        flash('Sign in to My shifts first.', 'bad');
        redirect('/coach/me');
    }
    $month = preg_match('/^\d{4}-\d{2}$/', (string) input('m', '')) ? (string) input('m') : date('Y-m', strtotime('first day of last month'));
    $staff = Db::one('SELECT * FROM staff WHERE id = ?', [(int) $me['id']]);
    if (($staff['pay_type'] ?? '') !== 'freelance') {
        flash('Invoices are only for freelance coaches.', 'bad');
        redirect('/coach/me?m=' . $month);
    }
    [$shifts, $extras] = coach_invoice_lines((int) $me['id'], $month);
    if (!$shifts && !$extras) {
        flash('No sessions on the rota for you in ' . date('F Y', strtotime("$month-01")) . '.', 'bad');
        redirect('/coach/me?m=' . $month);
    }
    $address = trim(mb_substr((string) input('address', ''), 0, 300));
    $payTo = trim(mb_substr((string) input('pay_details', ''), 0, 300));
    $biz = function_exists('business_details') ? business_details() : ['name' => 'Catalan Soccer', 'legal_name' => 'Catalan Soccer LLP', 'address' => 'Redcote Lane, Kirkstall, Leeds LS4 2AW', 'email' => 'inbox@catalansoccer.com', 'phone' => '07378 342588'];
    $no = coach_invoice_number($me, $month);
    $monthLabel = date('F Y', strtotime("$month-01"));
    $total = 0.0;
    $tbc = 0;
    foreach ($shifts as $r) {
        if ($r['rate'] === null) {
            $tbc++;
        } else {
            $total += (float) $r['rate'];
        }
    }
    foreach ($extras as $x) {
        $total += (float) $x['amount'];
    }
    $total = round($total, 2);

    $ink = [17, 24, 39]; $muted = [107, 114, 128]; $brand = [20, 50, 92]; $line = [209, 213, 219]; $red = [180, 35, 24];
    $L = 50.0; $R = Pdf::W - 50;
    $pdf = new Pdf();
    $pdf->addPage();
    $pdf->rect(0, 0, Pdf::W, 8, $brand);

    // From (the coach) on the left, invoice details on the right
    $pdf->text($L, 62, (string) $staff['name'], 20, true, $brand);
    $y = 80;
    $fromLines = array_merge($address !== '' ? preg_split('/\r\n|\r|\n|,\s*/', $address) : [], array_filter([(string) ($staff['email'] ?? ''), (string) ($staff['phone'] ?? '')]));
    foreach ($fromLines as $l) {
        if (trim($l) === '') {
            continue;
        }
        $pdf->text($L, $y, trim($l), 9.5, false, $muted);
        $y += 13;
    }
    $pdf->text($R, 62, 'INVOICE', 20, true, $ink, 'R');
    $pdf->text($R, 82, 'No. ' . $no, 10, false, $muted, 'R');
    $pdf->text($R, 96, 'Date ' . date('j M Y'), 10, false, $muted, 'R');
    $pdf->text($R, 110, 'Period ' . $monthLabel, 10, false, $muted, 'R');

    // Bill to
    $y = max($y, 124) + 22;
    $pdf->text($L, $y, 'BILL TO', 8.5, true, $muted);
    $y += 15;
    foreach (array_filter([$biz['legal_name'] ?? $biz['name'], $biz['address'], $biz['email']]) as $l) {
        $pdf->text($L, $y, $l, 10, false, $ink);
        $y += 14;
    }

    // Table header
    $header = function (float $y) use ($pdf, $L, $R, $muted) {
        $pdf->rect($L, $y, $R - $L, 22, [243, 244, 246]);
        $pdf->text($L + 8, $y + 15, 'DATE', 8.5, true, $muted);
        $pdf->text($L + 95, $y + 15, 'SESSION', 8.5, true, $muted);
        $pdf->text($R - 110, $y + 15, 'ROLE', 8.5, true, $muted);
        $pdf->text($R - 8, $y + 15, 'AMOUNT', 8.5, true, $muted, 'R');
        return $y + 38;
    };
    $y = $header($y + 16);
    $row = function (string $d, string $what, string $role, string $amt, bool $flag = false) use (&$y, $pdf, $L, $R, $ink, $red, $header) {
        if ($y > Pdf::H - 120) {
            $pdf->addPage();
            $y = $header(50);
        }
        $pdf->text($L + 8, $y, $d, 9.5, false, $ink);
        $w = Pdf::wrap($what, $R - $L - 230, 9.5);
        $pdf->text($L + 95, $y, $w[0] ?? $what, 9.5, false, $ink);
        $pdf->text($R - 110, $y, $role, 9.5, false, $ink);
        $pdf->text($R - 8, $y, $amt, 9.5, $flag, $flag ? $red : $ink, 'R');
        $pdf->line($L, $y + 7, $R, $y + 7, [235, 237, 240], 0.5);
        $y += 19;
    };
    $code = fn(?string $n) => $n ? (preg_match('/^\s*([A-Za-z]{1,3}\d+)\./', $n, $m) ? $m[1] : '') : '';
    $age = fn(?string $n) => $n ? (preg_match('/\b(NINO\/SUPER|SUPER\/MINI|MINI\/MAESTROS|NINOS?|SUPER|MINI|MAESTROS?)\s*$/i', $n, $m) ? strtoupper($m[1]) : '') : '';
    foreach ($shifts as $r) {
        $what = time_label($r['start_time']) . ($r['pitch'] !== '' ? ' · Pitch ' . $r['pitch'] : '') . ($r['class_name'] ? ' · ' . trim($code($r['class_name']) . ' ' . $age($r['class_name'])) : '');
        $row(date('D j M', strtotime($r['shift_date'])), $what, $r['role'] === 'lead' ? 'Lead coach' : 'Assistant',
            $r['rate'] === null ? 'TBC' : money((float) $r['rate']), $r['rate'] === null);
    }
    foreach ($extras as $x) {
        $kind = defined('STAFF_EXTRA_KINDS') ? (STAFF_EXTRA_KINDS[$x['kind']] ?? 'Other') : 'Extra';
        $row(date('D j M', strtotime($x['paid_for'])), $kind . ($x['description'] ? ': ' . $x['description'] : ''), 'Extra', money((float) $x['amount']));
    }

    // Totals
    if ($y > Pdf::H - 170) {
        $pdf->addPage();
        $y = 60;
    }
    $y += 14;
    $tx = $R - 220;
    $pdf->text($tx, $y, count($shifts) . ' session' . (count($shifts) === 1 ? '' : 's') . ($extras ? ' + ' . count($extras) . ' extra' . (count($extras) === 1 ? '' : 's') : ''), 10, false, $muted);
    $y += 22;
    $pdf->line($tx, $y - 12, $R, $y - 12, $line);
    $pdf->text($tx, $y, 'Total due', 13, true, $ink);
    $pdf->text($R - 8, $y, money($total), 13, true, $ink, 'R');
    if ($tbc) {
        $y += 18;
        $pdf->text($R - 8, $y, $tbc . ' session' . ($tbc === 1 ? '' : 's') . ' with the rate to be confirmed (not in the total)', 8.5, false, $red, 'R');
    }
    if ($payTo !== '') {
        $y += 34;
        $pdf->text($L, $y, 'PAYMENT DETAILS', 8.5, true, $muted);
        $y += 15;
        foreach (preg_split('/\r\n|\r|\n/', $payTo) as $l) {
            $y = $pdf->para($L, $y, trim($l), $R - $L, 10, false, $ink);
        }
    }

    $fy = Pdf::H - 50;
    $pdf->line($L, $fy - 16, $R, $fy - 16, $line);
    $pdf->text(Pdf::W / 2, $fy, 'Sessions and rates from the ' . $biz['name'] . ' rota for ' . $monthLabel . '.', 9, false, $muted, 'C');
    $pdf->text(Pdf::W / 2, $fy + 13, $no . ' · generated ' . date('j M Y'), 8, false, [156, 163, 175], 'C');

    // Record it against the month so the office's Coach invoices check fills in (never overwrites one the office entered)
    $ex = Db::one('SELECT * FROM coach_invoices WHERE staff_id = ? AND month = ?', [(int) $me['id'], $month]);
    if (!$ex) {
        Db::insert('coach_invoices', ['staff_id' => (int) $me['id'], 'month' => $month, 'amount' => $total, 'ref' => $no, 'note' => 'Created in the coach area ' . date('j M Y')]);
    } elseif (str_starts_with((string) $ex['note'], 'Created in the coach area')) {
        Db::run('UPDATE coach_invoices SET amount = ?, ref = ?, note = ? WHERE id = ?', [$total, $no, 'Created in the coach area ' . date('j M Y'), $ex['id']]);
    }
    audit('coach_invoice_pdf', 'staff', (int) $me['id'], ['month' => $month, 'total' => $total]);

    $out = $pdf->output('Invoice ' . $no);
    $file = preg_replace('/[^A-Za-z0-9-]+/', '-', (string) $staff['name']) . '-Invoice-' . $monthLabel . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . str_replace(' ', '-', $file) . '"');
    header('Content-Length: ' . strlen($out));
    header('Cache-Control: private, no-store');
    echo $out;
    exit;
}
