<?php
declare(strict_types=1);

/*
 * Card payment schedules on invoices (20 Oct 2026). An unpaid or part-paid invoice can carry the date a card
 * payment has been set up for (e.g. "taking it on 29 Oct"), so the Invoices list shows it isn't just chasing.
 * The list also shows families who pay by recurring card (RC day tag / Recurring Card status / Card toggle).
 */

function card_sched_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS invoice_card_schedules (
        invoice_id INT UNSIGNED NOT NULL PRIMARY KEY,
        pay_on DATE NOT NULL,
        set_by INT UNSIGNED NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/**
 * A one-off payment reference ("OO 29/10 £70", "OO £70 24/10", "OO 1/Nov £60 CS22533") → date and amount.
 * No year in the tag: this year, or next year if that date is more than 6 months ago.
 */
function oo_parse(string $tag): ?array
{
    if (!preg_match('/^\s*OO\b/i', $tag)) {
        return null;
    }
    $amount = preg_match('/£\s?(\d+(?:\.\d{1,2})?)/u', $tag, $m) ? (float) $m[1] : null;
    $d = $mo = $y = null;
    if (preg_match('#(?<![\d£.])(\d{1,2})\s*/\s*(\d{1,2})(?:\s*/\s*(\d{2,4}))?(?!\d)#', $tag, $m)) {
        [$d, $mo, $y] = [(int) $m[1], (int) $m[2], isset($m[3]) && $m[3] !== '' ? (int) $m[3] : null];
    } elseif (preg_match('#(?<![\d£.])(\d{1,2})\s*/?\s*(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)#i', $tag, $m)) {
        $d = (int) $m[1];
        $mo = array_search(strtolower($m[2]), ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true) + 1;
    }
    $date = null;
    if ($d && $mo && checkdate($mo, $d, 2024)) {
        if ($y === null) {
            $y = (int) date('Y');
            if (sprintf('%04d-%02d-%02d', $y, $mo, $d) < date('Y-m-d', strtotime('-6 months'))) {
                $y++;
            }
        } elseif ($y < 100) {
            $y += 2000;
        }
        if (checkdate($mo, $d, $y)) {
            $date = sprintf('%04d-%02d-%02d', $y, $mo, $d);
        }
    }
    return ['date' => $date, 'amount' => $amount, 'raw' => trim($tag)];
}

/** For a page of invoice rows: [invoice id => ['on' => date|null, 'rc' => day|null, 'card' => bool]] */
function card_sched_for(array $rows): array
{
    card_sched_table();
    $ids = array_values(array_unique(array_map(fn($r) => (int) $r['id'], $rows)));
    $fids = array_values(array_filter(array_unique(array_map(fn($r) => (int) ($r['family_id'] ?? 0), $rows))));
    $on = [];
    if ($ids) {
        foreach (Db::all('SELECT invoice_id, pay_on FROM invoice_card_schedules WHERE invoice_id IN (' . implode(',', $ids) . ')') as $s) {
            $on[(int) $s['invoice_id']] = $s['pay_on'];
        }
    }
    $fam = [];
    if ($fids) {
        foreach (Db::all(
            "SELECT f.*, (SELECT GROUP_CONCAT(t.name ORDER BY tg.source = '6b' SEPARATOR '||') FROM taggings tg JOIN tags t ON t.id = tg.tag_id
                WHERE tg.related_type = 'family' AND tg.related_id = f.id AND t.name LIKE 'RC%') AS rc_tags
             FROM families f WHERE f.id IN (" . implode(',', $fids) . ')'
        ) as $f) {
            $rc = $f['rc_tags'] !== null && function_exists('rc_day') ? rc_day($f['rc_tags']) : null;
            $fam[(int) $f['id']] = [
                'rc' => $rc,
                'card' => $rc !== null || $f['rc_tags'] !== null || !empty($f['pays_card'])
                    || stripos((string) $f['membership_status'], 'recurring card') !== false,
                'oo' => null,
            ];
        }
        // One-off payment references (OO …): the latest dated one per family
        foreach (Db::all(
            "SELECT tg.related_id, t.name FROM taggings tg JOIN tags t ON t.id = tg.tag_id
             WHERE tg.related_type = 'family' AND tg.related_id IN (" . implode(',', $fids) . ") AND t.name LIKE 'OO%'"
        ) as $t) {
            $o = oo_parse((string) $t['name']);
            $fid = (int) $t['related_id'];
            if ($o && isset($fam[$fid]) && (!$fam[$fid]['oo'] || (string) $o['date'] > (string) $fam[$fid]['oo']['date'])) {
                $fam[$fid]['oo'] = $o;
            }
        }
    }
    $out = [];
    foreach ($rows as $r) {
        $f = $fam[(int) ($r['family_id'] ?? 0)] ?? ['rc' => null, 'card' => false, 'oo' => null];
        $out[(int) $r['id']] = ['on' => $on[(int) $r['id']] ?? null] + $f;
    }
    return $out;
}

/** Badge for the Invoices list (only for unpaid / part-paid invoices). */
function card_sched_badge(?array $i, string $status): string
{
    if (!$i || !in_array($status, ['not_paid', 'part_paid'], true)) {
        return '';
    }
    if ($i['on']) {
        $d = date('j M', strtotime($i['on']));
        return $i['on'] < date('Y-m-d')
            ? ' <span class="badge bad cs-badge" title="A card payment was scheduled for ' . e(fdate($i['on'])) . ' but the invoice is still unpaid">💳 Card was due ' . e($d) . ' · check</span>'
            : ' <span class="badge cs-badge cs-due" title="Card payment scheduled for ' . e(fdate($i['on'])) . '">💳 Card scheduled ' . e($d) . '</span>';
    }
    if (!empty($i['oo'])) {
        $o = $i['oo'];
        $amt = $o['amount'] !== null ? ' · £' . (fmod((float) $o['amount'], 1.0) ? number_format((float) $o['amount'], 2) : number_format((float) $o['amount'])) : '';
        if (!$o['date']) {
            return ' <span class="badge cs-badge cs-due" title="One-off payment reference: ' . e($o['raw']) . '">💳 One-off: ' . e($o['raw']) . '</span>';
        }
        $d = date('j M', strtotime($o['date']));
        return $o['date'] < date('Y-m-d')
            ? ' <span class="badge bad cs-badge" title="One-off payment (' . e($o['raw']) . ') was due ' . e(fdate($o['date'])) . ' but the invoice is still unpaid">💳 One-off was due ' . e($d) . $amt . ' · check</span>'
            : ' <span class="badge cs-badge cs-due" title="One-off payment reference: ' . e($o['raw']) . '">💳 One-off ' . e($d) . $amt . '</span>';
    }
    if ($i['rc']) {
        return ' <span class="badge cs-badge cs-due" title="Pays by recurring card each month">💳 Card monthly · ' . e(rc_ordinal((int) $i['rc'])) . '</span>';
    }
    if ($i['card']) {
        return ' <span class="badge neutral cs-badge" title="Family is marked as paying by card, but no date is set">💳 Card payer</span>';
    }
    return '';
}

/** POST /invoices/{id}/card-schedule — set or clear the card payment date. */
function invoices_card_schedule(int $id): void
{
    Auth::require();
    card_sched_table();
    $inv = Db::one('SELECT id, family_id FROM invoices WHERE id = ?', [$id]) ?? not_found();
    $back = (string) input('back', '/invoices');
    if (!str_starts_with($back, '/') || str_starts_with($back, '//')) {
        $back = '/invoices';
    }
    $d = trim((string) input('pay_on', ''));
    $note = function (string $body) use ($inv): void {
        if ($inv['family_id']) {
            Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $inv['family_id'], 'user_id' => Auth::id(), 'body' => $body]);
        }
    };
    if ($d === '' || input('clear') === '1') {
        Db::run('DELETE FROM invoice_card_schedules WHERE invoice_id = ?', [$id]);
        $note("Card payment schedule removed from invoice #$id.");
        audit('card_schedule_cleared', 'invoice', $id, []);
        flash("Card schedule removed from invoice #$id.");
        redirect($back);
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !strtotime($d)) {
        flash('Pick a valid date for the card payment.', 'bad');
        redirect($back);
    }
    Db::run(
        'INSERT INTO invoice_card_schedules (invoice_id, pay_on, set_by) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE pay_on = VALUES(pay_on), set_by = VALUES(set_by)',
        [$id, $d, Auth::id()]
    );
    $note('Card payment scheduled for ' . fdate($d) . " (invoice #$id).");
    audit('card_schedule_set', 'invoice', $id, ['pay_on' => $d]);
    flash("Invoice #$id: card payment scheduled for " . fdate($d) . '.');
    redirect($back);
}