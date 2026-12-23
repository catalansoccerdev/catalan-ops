<?php
declare(strict_types=1);

/*
 * Sales: every enquiry Maki and Olly convert (or lose), with what was paid on the day,
 * what's still owed and payment links sent for later. Replaces the Sales Tracker tab in Sales Master.
 * The screen breaks it down by day, by week and by salesperson.
 */

const SALE_OUTCOMES = [
    'converted' => 'Member',
    'trial' => 'Trial booked',
    'failed_trial' => 'Failed trial',
    'lost' => 'Lost',
];
const SALE_PAYMENTS = [
    'full' => 'Paid in full',
    'part' => 'Part paid',
    'link' => 'Link sent',
    'cash' => 'Cash in person',
    'none' => 'No payment',
];
const SALE_SOURCES = ['Website', '6B', 'Phone', 'Referral', 'Returning', 'Sibling', 'Additional Class', 'Camps', 'META', 'Walk-in', 'Other'];
const SALE_MEMBERSHIPS = ['Full Membership', 'Payment Plan'];

/** Current salespeople (setting "sales_people"). People who have left still show in the weeks they made sales. */
function sales_people(): array
{
    return array_values(array_filter(array_map('trim', explode(',', setting('sales_people', 'Maki, Olly')))));
}

/** The salesperson name for the logged-in person: the sales_people entry matching their first name. */
function sales_seller_for_user(): string
{
    $first = strtolower((string) strtok(trim((string) (Auth::user()['name'] ?? '')), ' '));
    foreach (sales_people() as $p) {
        if (strtolower((string) strtok($p, ' ')) === $first) {
            return $p;
        }
    }
    return ucfirst($first);
}

function sales_monday(string $date): string
{
    $t = strtotime($date) ?: time();
    return date('Y-m-d', strtotime('-' . ((int) date('N', $t) - 1) . ' days', $t));
}

/** "full" / "part" / "link" / "none" worked out from the amounts unless staff said a link was sent. */
function sale_payment_from(string $chosen, float $paid, float $total, string $outcome): string
{
    if ($chosen === 'cash') {
        return $paid >= $total && $total > 0 ? 'full' : 'cash';
    }
    if ($chosen === 'link') {
        return $paid >= $total && $total > 0 ? 'full' : 'link';
    }
    if ($total > 0 && $paid >= $total) {
        return 'full';
    }
    if ($paid > 0) {
        return 'part';
    }
    return $outcome === 'converted' && $total > 0 ? 'link' : 'none';
}

/** SQL sum of what's still to come in on a sale. */
// When the sale raised an invoice in Ops, what's owed comes from that invoice (so a payment recorded there counts here too).
// 9 Nov 2026: a voided invoice owes nothing; a sale with no invoice (e.g. imported from Sales Master) owes no more than the
// family still owes on its Ops invoices, so links clear themselves once the family is paid up.
const SALE_OWING_SQL = "(CASE WHEN inv.id IS NOT NULL THEN IF(inv.status = 'void', 0, GREATEST(inv.total - inv.paid_amount, 0)) + GREATEST(s.next_invoice - s.next_paid, 0)
    WHEN s.family_id IS NOT NULL THEN LEAST(GREATEST(s.invoice_total - s.paid_now, 0) + GREATEST(s.next_invoice - s.next_paid, 0),
        (SELECT COALESCE(SUM(GREATEST(fo.total - fo.paid_amount, 0)), 0) FROM invoices fo WHERE fo.family_id = s.family_id AND fo.status IN ('not_paid','part_paid')))
    ELSE GREATEST(s.invoice_total - s.paid_now, 0) + GREATEST(s.next_invoice - s.next_paid, 0) END)";
const SALE_PAY_METHODS = ['CARD' => 'Card', 'CASH' => 'Cash', 'BACS' => 'Bank transfer'];

function sales_tally(array &$bucket, array $s): void
{
    $bucket[$s['outcome']]++;
    $bucket['taken'] += (float) $s['paid_now'] + (float) $s['next_paid'];
    if ($s['outcome'] === 'converted') {
        $bucket['value'] += (float) $s['invoice_total'] + (float) $s['next_invoice'];
        $bucket['owing'] += (float) $s['owing'];
    }
    $bucket['links'] += $s['payment'] === 'link' ? 1 : 0;
}

/** GET /sales — the week (or a chosen week) broken down by day and salesperson, plus the last 12 weeks. */
function sales_index(): void
{
    Auth::require();
    $week = sales_monday((string) input('week', date('Y-m-d')));
    $end = date('Y-m-d', strtotime($week . ' +6 days'));
    $seller = (string) input('seller', '');
    $people = sales_people();
    if (Auth::isDaily()) {
        // 23 Dec 2026: day-to-day logins (Maki) see their own sales, not the team's
        $seller = sales_seller_for_user();
        $people = [$seller];
    }
    $sellerSql = $seller !== '' ? ' AND s.seller = ' . Db::pdo()->quote($seller) : '';

    $sales = Db::all(
        "SELECT s.*, f.name AS family, f.membership_status, p.name AS programme, " . SALE_OWING_SQL . " AS owing
         FROM sales s LEFT JOIN families f ON f.id = s.family_id LEFT JOIN programmes p ON p.id = s.programme_id
         LEFT JOIN invoices inv ON inv.id = s.invoice_id
         WHERE s.sale_date BETWEEN ? AND ? $sellerSql ORDER BY s.sale_date DESC, s.id DESC",
        [$week, $end]
    );

    // Totals per salesperson for the week.
    $blank = ['converted' => 0, 'trial' => 0, 'failed_trial' => 0, 'lost' => 0, 'taken' => 0.0, 'value' => 0.0, 'owing' => 0.0, 'links' => 0];
    $bySeller = [];
    foreach ($people as $p) {
        $bySeller[$p] = $blank;
    }
    $days = [];
    for ($i = 0; $i < 7; $i++) {
        $d = date('Y-m-d', strtotime("$week +$i days"));
        $days[$d] = ['all' => $blank, 'seller' => []];
    }
    $total = $blank;
    foreach ($sales as $s) {
        $who = $s['seller'];
        $bySeller[$who] ??= $blank;
        sales_tally($bySeller[$who], $s);
        sales_tally($total, $s);
        sales_tally($days[$s['sale_date']]['all'], $s);
        $days[$s['sale_date']]['seller'][$who] = ($days[$s['sale_date']]['seller'][$who] ?? 0) + ($s['outcome'] === 'converted' ? 1 : 0);
    }
    $people = array_keys($bySeller); // current salespeople, plus anyone else who sold in this week

    // Last 12 weeks, members signed per salesperson.
    $from12 = date('Y-m-d', strtotime($week . ' -11 weeks'));
    $weeks = [];
    for ($i = 0; $i < 12; $i++) {
        $weeks[date('Y-m-d', strtotime("$from12 +$i weeks"))] = ['seller' => [], 'converted' => 0, 'trial' => 0, 'taken' => 0.0, 'value' => 0.0];
    }
    foreach (Db::all(
        "SELECT DATE_SUB(s.sale_date, INTERVAL WEEKDAY(s.sale_date) DAY) AS wk, s.seller,
            SUM(s.outcome = 'converted') AS converted, SUM(s.outcome = 'trial') AS trial,
            SUM(s.paid_now + s.next_paid) AS taken, SUM(IF(s.outcome = 'converted', s.invoice_total + s.next_invoice, 0)) AS value
         FROM sales s WHERE s.sale_date BETWEEN ? AND ? $sellerSql GROUP BY wk, s.seller",
        [$from12, $end]
    ) as $r) {
        if (!isset($weeks[$r['wk']])) {
            continue;
        }
        $weeks[$r['wk']]['seller'][$r['seller']] = (int) $r['converted'];
        $weeks[$r['wk']]['converted'] += (int) $r['converted'];
        $weeks[$r['wk']]['trial'] += (int) $r['trial'];
        $weeks[$r['wk']]['taken'] += (float) $r['taken'];
        $weeks[$r['wk']]['value'] += (float) $r['value'];
    }

    // This month so far (of the chosen week's month) and payment links still waiting, any week.
    $monthStart = date('Y-m-01', strtotime($end));
    $month = Db::one(
        "SELECT SUM(s.outcome = 'converted') AS converted, SUM(s.outcome = 'trial') AS trial,
            COALESCE(SUM(s.paid_now + s.next_paid), 0) AS taken, COALESCE(SUM(IF(s.outcome = 'converted', s.invoice_total + s.next_invoice, 0)), 0) AS value
         FROM sales s WHERE s.sale_date BETWEEN ? AND LAST_DAY(?) $sellerSql",
        [$monthStart, $monthStart]
    );
    $waitRows = Db::all(
        "SELECT s.*, f.name AS family, " . SALE_OWING_SQL . " AS owing,
            (SELECT COALESCE(SUM(GREATEST(fi.total - fi.paid_amount, 0)), 0) FROM invoices fi WHERE fi.family_id = s.family_id AND fi.status IN ('not_paid','part_paid')) AS fam_owes
         FROM sales s LEFT JOIN families f ON f.id = s.family_id
         LEFT JOIN invoices inv ON inv.id = s.invoice_id
         WHERE s.outcome IN ('converted','trial') AND s.payment IN ('link','cash','part') AND " . SALE_OWING_SQL . " > 0 $sellerSql
         ORDER BY COALESCE(s.link_due_on, s.sale_date), s.sale_date LIMIT 500"
    );
    // One line per family (9 Nov 2026), never more than the family owes on its invoices
    $waiting = [];
    foreach ($waitRows as $w) {
        $k = $w['family_id'] ? 'f' . $w['family_id'] : 's' . $w['id'];
        if (!isset($waiting[$k])) {
            $w['ids'] = [(int) $w['id']];
            $w['links'] = 1;
            $w['kids'] = $w['child_name'] ? [$w['child_name']] : [];
            $waiting[$k] = $w;
            continue;
        }
        $waiting[$k]['ids'][] = (int) $w['id'];
        $waiting[$k]['links']++;
        $waiting[$k]['owing'] = (float) $waiting[$k]['owing'] + (float) $w['owing'];
        if ($w['child_name'] && !in_array($w['child_name'], $waiting[$k]['kids'], true)) {
            $waiting[$k]['kids'][] = $w['child_name'];
        }
    }
    foreach ($waiting as &$g) {
        if ($g['family_id']) {
            $g['owing'] = min((float) $g['owing'], (float) $g['fam_owes']);
        }
        $g['child_name'] = implode(', ', $g['kids']);
    }
    unset($g);
    $waiting = array_values(array_filter($waiting, fn($g) => (float) $g['owing'] > 0.004));

    render('sales/index', compact('week', 'end', 'seller', 'people', 'sales', 'bySeller', 'days', 'total', 'weeks', 'month', 'monthStart', 'waiting') + ['title' => 'Sales']);
}

/** Look a family up by name, email, phone or CS ref (for the "who was it?" box). */
function sales_family_matches(string $q): array
{
    $q = trim($q);
    if ($q === '') {
        return [];
    }
    if (ctype_digit($q) && strlen($q) <= 7) {
        return Db::all('SELECT id, name, email, phone, membership_status, legacy_id FROM families WHERE legacy_id = ? OR id = ? LIMIT 10', [(int) $q, (int) $q]);
    }
    $digits = preg_replace('/\D+/', '', $q);
    if (strlen($digits) >= 9) {
        return Db::all('SELECT id, name, email, phone, membership_status, legacy_id FROM families WHERE ' . sql_phone10('phone') . ' = ? OR ' . sql_phone10('phone2') . ' = ? LIMIT 10', [substr($digits, -10), substr($digits, -10)]);
    }
    $like = '%' . $q . '%';
    return Db::all(
        'SELECT f.id, f.name, f.email, f.phone, f.membership_status, f.legacy_id FROM families f
         WHERE f.name LIKE ? OR f.email LIKE ? OR EXISTS (SELECT 1 FROM children c WHERE c.family_id = f.id AND CONCAT(c.first_name, \' \', COALESCE(c.last_name, \'\')) LIKE ?)
         ORDER BY f.id DESC LIMIT 15',
        [$like, $like, $like]
    );
}

function sales_form_data(?array $sale, ?int $familyId): array
{
    $family = $familyId ? Db::one('SELECT * FROM families WHERE id = ?', [$familyId]) : null;
    $children = $family ? Db::all('SELECT id, first_name, last_name, date_of_birth FROM children WHERE family_id = ? ORDER BY first_name', [$family['id']]) : [];
    $classes = Db::all(
        "SELECT id, name, price, status FROM programmes WHERE archived = 0 AND status IN ('live','pending') AND type = 'class'
         AND name NOT LIKE '%holding credit%' ORDER BY status = 'live' DESC, name"
    );
    if (function_exists('classes_in_day_order')) {
        $classes = classes_in_day_order($classes); // Monday to Sunday, by time and pitch
    }
    $me = (string) (Auth::user()['name'] ?? '');
    $people = sales_people();
    if ($sale && !in_array($sale['seller'], $people, true)) {
        $people[] = $sale['seller'];
    }
    $defaultSeller = '';
    foreach ($people as $p) {
        if ($me !== '' && stripos($me, $p) === 0) {
            $defaultSeller = $p;
        }
    }
    $invoice = $sale && !empty($sale['invoice_id']) ? Db::one('SELECT id, total, paid_amount, status FROM invoices WHERE id = ?', [$sale['invoice_id']]) : null;
    return compact('family', 'children', 'classes', 'people', 'defaultSeller', 'invoice');
}

/** GET /sales/new — log a sale, optionally for ?family=ID. Without a family, search for one first. */
function sales_new(): void
{
    Auth::require();
    $familyId = (int) input('family', 0) ?: null;
    $q = (string) input('q', '');
    $matches = !$familyId && $q !== '' ? sales_family_matches($q) : [];
    $prefill = function_exists('sales_convert_prefill') ? sales_convert_prefill($familyId) : [];
    render('sales/form', sales_form_data(null, $familyId) + ['sale' => null, 'prefill' => $prefill, 'q' => $q, 'matches' => $matches, 'title' => 'Log a sale']);
}

/** GET /sales/{id}/edit */
function sales_edit(int $id): void
{
    Auth::require();
    $sale = Db::one('SELECT * FROM sales WHERE id = ?', [$id]) ?? not_found();
    render('sales/form', sales_form_data($sale, $sale['family_id'] ? (int) $sale['family_id'] : null) + ['sale' => $sale, 'q' => '', 'matches' => [], 'title' => 'Edit sale']);
}

/** Read and check the form. Returns [row, error]. */
function sales_form_input(): array
{
    // "Cash in person" payment option (20 Oct 2026): widen the ENUM once. Runs before any transaction.
    if (bk_get('sales_cash_enum', '') !== '1') {
        Db::run("ALTER TABLE sales MODIFY payment ENUM('full','part','link','cash','none') NOT NULL DEFAULT 'full'");
        bk_set('sales_cash_enum', '1');
    }
    $seller = trim(mb_substr((string) input('seller', ''), 0, 60));
    $date = (string) input('sale_date', date('Y-m-d'));
    $outcome = (string) input('outcome', 'converted');
    $money = fn(string $k) => max(0.0, (float) (parse_money(input($k, '')) ?? 0));
    $row = [
        'seller' => $seller,
        'sale_date' => $date,
        'outcome' => isset(SALE_OUTCOMES[$outcome]) ? $outcome : 'converted',
        'source' => mb_substr(trim((string) input('source', '')), 0, 40) ?: null,
        'membership' => mb_substr(trim((string) input('membership', '')), 0, 40) ?: null,
        'paid_now' => $money('paid_now'),
        'invoice_total' => $money('invoice_total'),
        'next_paid' => $money('next_paid'),
        'next_invoice' => $money('next_invoice'),
        'link_due_on' => valid_date((string) input('link_due_on', '')) ? (string) input('link_due_on') : null,
        'audit_ok' => in_array(input('audit_ok', ''), ['yes', 'no', 'na'], true) ? input('audit_ok') : null,
        'note' => mb_substr(trim((string) input('note', '')), 0, 255) ?: null,
        'parent_name' => mb_substr(trim((string) input('parent_name', '')), 0, 190) ?: null,
        'child_name' => mb_substr(trim((string) input('child_name', '')), 0, 190) ?: null,
        'class_label' => mb_substr(trim((string) input('class_label', '')), 0, 80) ?: null,
        'cs_ref' => ctype_digit((string) input('cs_ref', '')) ? (int) input('cs_ref') : null,
    ];
    $chosen = (string) input('payment', '');
    if ($chosen === 'full' && $row['paid_now'] <= 0) {
        $row['paid_now'] = $row['invoice_total'];
    }
    $row['payment'] = sale_payment_from($chosen, $row['paid_now'], $row['invoice_total'], $row['outcome']);
    if ($chosen === 'none' && $row['paid_now'] <= 0) {
        $row['payment'] = 'none';
    }
    if ($row['outcome'] === 'lost' || $row['outcome'] === 'failed_trial') {
        $row['payment'] = $row['paid_now'] > 0 ? $row['payment'] : 'none';
    }
    // Trial with an invoice to pay later (9 Nov 2026): counts as owing like a member's payment link
    if ($row['outcome'] === 'trial' && input('trial_invoice') === '1' && $row['invoice_total'] > 0) {
        $row['payment'] = sale_payment_from($chosen === 'none' ? 'link' : $chosen, $row['paid_now'], $row['invoice_total'], 'converted');
    }

    // Family, child and class links.
    $familyId = (int) input('family_id', 0) ?: null;
    if (!$familyId && $row['cs_ref']) {
        $familyId = (int) Db::value('SELECT id FROM families WHERE legacy_id = ?', [$row['cs_ref']]) ?: null;
    }
    $family = $familyId ? Db::one('SELECT id, name, legacy_id FROM families WHERE id = ?', [$familyId]) : null;
    $row['family_id'] = $family ? (int) $family['id'] : null;
    if ($family) {
        $row['parent_name'] = $family['name'];
        $row['cs_ref'] = $family['legacy_id'] ? (int) $family['legacy_id'] : $row['cs_ref'];
    }
    $childId = (int) input('child_id', 0) ?: null;
    $child = $childId && $family ? Db::one('SELECT id, first_name, last_name FROM children WHERE id = ? AND family_id = ?', [$childId, $family['id']]) : null;
    $row['child_id'] = $child ? (int) $child['id'] : null;
    if ($child) {
        $row['child_name'] = trim($child['first_name'] . ' ' . $child['last_name']);
    }
    $progId = (int) input('programme_id', 0) ?: null;
    $prog = $progId ? Db::one('SELECT id, name FROM programmes WHERE id = ?', [$progId]) : null;
    $row['programme_id'] = $prog ? (int) $prog['id'] : null;
    if ($prog) {
        $row['class_label'] = mb_substr($prog['name'], 0, 80);
    }

    if ($seller === '') {
        return [$row, 'Choose who made the sale.'];
    }
    if (!valid_date($date)) {
        return [$row, 'Check the date.'];
    }
    if (!$row['family_id'] && !$row['parent_name'] && !$row['child_name']) {
        return [$row, 'Pick the family (or type the parent or child name).'];
    }
    return [$row, null];
}

/** Move the family's 6B-style status on: member → "Active Member / …", trial → "TRIALIST". */
function sales_update_family_status(array $row): ?string
{
    if (!$row['family_id'] || !in_array($row['outcome'], ['converted', 'trial'], true)) {
        return null;
    }
    $from = (string) Db::value('SELECT membership_status FROM families WHERE id = ?', [$row['family_id']]);
    if ($row['outcome'] === 'converted') {
        if (stripos($from, 'active member') === 0) {
            return null;
        }
        $suffix = membership_suffix($from);
        $to = 'Active Member' . ($suffix !== '' && stripos($from, 'lapsed') === 0 ? " / $suffix" : '');
    } else {
        if (stripos($from, 'active member') === 0 || strcasecmp($from, 'TRIALIST') === 0) {
            return null;
        }
        $to = 'TRIALIST';
    }
    Db::run('UPDATE families SET membership_status = ?, hot_lead = 0, updated_at = NOW() WHERE id = ?', [$to, $row['family_id']]);
    return $from !== '' ? "$from → $to" : $to;
}

/**
 * The "one step" part of logging a sale: add the child if they're new, put them in the class,
 * raise the invoice for the amount sold and record what was paid today. Fills in child/enrolment/invoice on $row.
 * Returns short messages for the flash.
 */
function sales_enrol_and_invoice(array &$row): array
{
    $msgs = [];
    $row['enrolment_id'] = null;
    $row['invoice_id'] = null;
    if (!$row['family_id']) {
        return $msgs;
    }
    $family = Db::one('SELECT id, dd_status FROM families WHERE id = ?', [$row['family_id']]);

    // New child typed in on the sale form.
    $first = trim(mb_substr((string) input('new_first_name', ''), 0, 120));
    if (!$row['child_id'] && $first !== '') {
        $dob = (string) input('new_date_of_birth', '');
        $dob = valid_date($dob) && $dob < date('Y-m-d') ? $dob : null;
        $last = trim(mb_substr((string) input('new_last_name', ''), 0, 120)) ?: null;
        $existing = Db::value('SELECT id FROM children WHERE family_id = ? AND LOWER(first_name) = LOWER(?) LIMIT 1', [$row['family_id'], $first]);
        $row['child_id'] = $existing ? (int) $existing : Db::insert('children', [
            'family_id' => $row['family_id'], 'first_name' => $first, 'last_name' => $last, 'date_of_birth' => $dob, 'status' => 'Active',
        ]);
        $row['child_name'] = trim($first . ' ' . ($last ?? ''));
        if (!$existing) {
            $msgs[] = $first . ' added to the family.';
        }
    }

    $isTrial = $row['outcome'] === 'trial';
    if (input('enrol') !== '1' || !in_array($row['outcome'], ['converted', 'trial'], true)) {
        return $msgs;
    }
    if (!$row['child_id'] || !$row['programme_id']) {
        $msgs[] = 'Child not enrolled: pick ' . (!$row['child_id'] ? 'the child' : 'the class') . ' to enrol them.';
        return $msgs;
    }
    $programme = Db::one("SELECT * FROM programmes WHERE id = ? AND archived = 0 AND status IN ('live','pending')", [$row['programme_id']]);
    if (!$programme) {
        $msgs[] = 'Child not enrolled: that class is no longer open.';
        return $msgs;
    }
    $first = strtok((string) $row['child_name'], ' ') ?: 'Child';
    $existing = Db::one('SELECT * FROM enrolments WHERE programme_id = ? AND child_id = ?', [$programme['id'], $row['child_id']]);
    if ($existing && $existing['status'] === 'active' && (empty($existing['trial']) || $isTrial)) {
        $row['enrolment_id'] = (int) $existing['id'];
        $msgs[] = "$first was already in {$programme['name']}, so no new invoice was raised.";
        return $msgs;
    }
    if ($existing && $existing['status'] === 'active') { // a trialist becoming a member
        Db::run('UPDATE enrolments SET trial = 0, trial_on = NULL, joined_on = ? WHERE id = ?', [date('Y-m-d'), $existing['id']]);
        $row['enrolment_id'] = (int) $existing['id'];
        if (function_exists('cs_auto_on') && cs_auto_on() && $row['family_id']) {
            cs_assign((int) $row['family_id']);
        }
        } elseif ($existing) {
        Db::run("UPDATE enrolments SET status = 'active', left_on = NULL, left_reason = NULL, moved_to = NULL, not_renewing = 0,
            not_renewing_reason = NULL, not_renewing_on = NULL, joined_on = ? WHERE id = ?", [date('Y-m-d'), $existing['id']]);
        $row['enrolment_id'] = (int) $existing['id'];
    } else {
        $row['enrolment_id'] = Db::insert('enrolments', ['programme_id' => $programme['id'], 'child_id' => $row['child_id'],
            'family_id' => $row['family_id'], 'status' => 'active', 'joined_on' => date('Y-m-d'), 'trial' => $isTrial ? 1 : 0]);
    }
    if ($isTrial) {
        $tOn = (string) input('trial_on', '');
        Db::run('UPDATE enrolments SET trial = 1, trial_on = ? WHERE id = ?', [valid_date($tOn) ? $tOn : null, $row['enrolment_id']]);
        enrolment_note($row['child_id'], 'Trial booked in ' . $programme['name'] . (valid_date($tOn) ? ' on ' . fdate($tOn) : '') . ' (sale by ' . $row['seller'] . ').');
        if (input('trial_invoice') !== '1' || (float) $row['invoice_total'] <= 0) {
            $msgs[] = "$first booked into {$programme['name']} as a trialist (counts towards the class limit, no invoice).";
            return $msgs;
        }
        // 9 Nov 2026: a trial can also have an invoice raised now, for the parent to pay later
        $msgs[] = "$first booked into {$programme['name']} as a trialist (counts towards the class limit).";
    } else {
        Db::run('UPDATE enrolments SET trial = 0, trial_on = NULL WHERE id = ?', [$row['enrolment_id']]);
        enrolment_note($row['child_id'], 'Enrolled in ' . $programme['name'] . ' (sale by ' . $row['seller'] . ').');
        $msgs[] = "$first enrolled in {$programme['name']}.";
        // Every new member also goes into the New Members class for the term of their first class (12 Nov 2026)
        if (function_exists('nm_add_child') && !nm_is($programme) && ($nmMsg = nm_add_child((int) $row['child_id'], (int) $row['family_id'], $programme))) {
            $msgs[] = $nmMsg;
        }
    }

    $total = (float) $row['invoice_total'];
    if ($total > 0) {
        $price = $programme['price'] !== null ? (float) $programme['price'] : null;
        $note = ($isTrial ? 'Trial booked by ' : 'Sold by ') . $row['seller'] . ($price !== null && abs($price - $total) >= 0.005 ? '. Class price ' . money($price) . ', charged ' . money($total) : '')
            . ($row['note'] ? '. ' . $row['note'] : '');
        $method = (string) input('pay_method', 'CARD');
        $method = isset(SALE_PAY_METHODS[$method]) ? $method : 'CARD';
        $row['invoice_id'] = invoice_create([
            'family_id' => $row['family_id'], 'programme_id' => $programme['id'], 'enrolment_id' => $row['enrolment_id'],
            'description' => null, 'total' => $total,
            'method' => $row['payment'] === 'cash' && $row['paid_now'] <= 0 ? 'CASH' : (($family['dd_status'] ?? '') === 'DD' && $row['paid_now'] <= 0 ? 'DIRECT_DEBIT' : ($row['paid_now'] > 0 ? $method : null)),
            'issued_on' => date('Y-m-d'), 'notes' => mb_substr($note, 0, 1000),
        ]);
        $paid = min((float) $row['paid_now'], $total);
        if ($paid > 0) {
            Db::insert('invoice_payments', [
                'invoice_id' => $row['invoice_id'], 'amount' => $paid, 'paid_on' => min($row['sale_date'], date('Y-m-d')),
                'method' => $method, 'note' => 'Taken on the sale by ' . $row['seller'], 'user_id' => Auth::id(),
            ]);
            invoice_apply_payment_change($row['invoice_id'], $paid);
        }
        $msgs[] = 'Invoice raised for ' . money($total) . ($paid > 0 ? ', ' . money($paid) . ' paid' . ($paid < $total ? ', ' . money($total - $paid) . ' to come' : '') : '') . '.';
    }
    return $msgs;
}

/** Another new-member/trial sale for the same child (or same family, if no child is picked) on the same day. */
function sales_same_day_dupe(array $row): ?array
{
    if (!$row['family_id'] || !in_array($row['outcome'], ['converted', 'trial'], true)) {
        return null;
    }
    $newFirst = strtolower(trim((string) input('new_first_name', '')));
    foreach (Db::all("SELECT id, child_id, child_name, outcome, seller FROM sales WHERE family_id = ? AND sale_date = ? AND outcome IN ('converted','trial') ORDER BY id DESC", [$row['family_id'], $row['sale_date']]) as $d) {
        $theirFirst = strtolower((string) strtok((string) $d['child_name'], ' '));
        if (($row['child_id'] && (int) $d['child_id'] === (int) $row['child_id'])
            || (!$row['child_id'] && $newFirst !== '' && $theirFirst === $newFirst)
            || (!$row['child_id'] && $newFirst === '')) {
            return $d;
        }
    }
    return null;
}

/** POST /sales */
function sales_create(): void
{
    Auth::require();
    [$row, $error] = sales_form_input();
    if ($error) {
        flash($error, 'bad');
        redirect('/sales/new' . ($row['family_id'] ? '?family=' . $row['family_id'] : ''));
    }
    // A new member or trial needs its class (otherwise nobody is enrolled and the sale gets logged twice).
    if (in_array($row['outcome'], ['converted', 'trial'], true) && !$row['programme_id']) {
        flash('Pick the class first. A new member or trial can\'t be logged without the class they\'re joining.', 'bad');
        redirect('/sales/new' . ($row['family_id'] ? '?family=' . $row['family_id'] : ''));
    }
    // 16 Nov 2026 (Matt): no payment option is ticked to start with, so one must be picked (stops "paid in full" by mistake)
    if (in_array($row['outcome'], ['converted', 'trial'], true) && !in_array((string) input('payment', ''), ['full', 'part', 'link', 'cash', 'none'], true)) {
        flash('Choose how they paid: full payment, part payment, link sent, cash in person or no payment (trial).', 'bad');
        redirect('/sales/new' . ($row['family_id'] ? '?family=' . $row['family_id'] : ''));
    }
    // 30 Nov 2026: "Converting a trial?" on the form turns that trial sale into this member sale (counted once). See salesconvert.php.
    $convId = (int) input('convert_trial', 0);
    if ($convId && $row['outcome'] === 'converted' && $row['family_id'] && function_exists('sales_convert_trial')) {
        $trialSale = Db::one("SELECT * FROM sales WHERE id = ? AND family_id = ? AND outcome = 'trial'", [$convId, $row['family_id']]);
        if ($trialSale) {
            sales_convert_trial($row, $trialSale);
        }
    }
    // Same child already sold today: change that sale rather than logging a second one.
    if ($dupe = sales_same_day_dupe($row)) {
        flash(($dupe['child_name'] ?: 'This family') . ' already has a sale logged today (' . SALE_OUTCOMES[$dupe['outcome']] . ' by ' . $dupe['seller'] . '). Update that sale here instead of logging a second one.', 'bad');
        redirect('/sales/' . (int) $dupe['id'] . '/edit');
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $done = sales_enrol_and_invoice($row);
        // Next term's class picked under "Also sold next term" (salesnext.php)
        $done = array_merge($done, function_exists('sales_next_term_enrol') ? sales_next_term_enrol($row) : []);
        $id = Db::insert('sales', $row + ['created_by' => Auth::id()]);
        $statusChange = input('update_status') === '1' ? sales_update_family_status($row) : null;
        // Second class sold at the same time (2 Nov 2026): its own sale (source "Additional Class") with its own invoice.
        $second = null;
        $prog2 = (int) input('programme_id2', 0);
        if ($prog2 && $row['family_id'] && in_array($row['outcome'], ['converted', 'trial'], true) && $prog2 !== (int) $row['programme_id']) {
            $p2 = Db::one('SELECT id, name FROM programmes WHERE id = ?', [$prog2]);
            if ($p2) {
                $row2 = $row;
                $row2['programme_id'] = (int) $p2['id'];
                $row2['class_label'] = mb_substr($p2['name'], 0, 80);
                $row2['source'] = 'Additional Class';
                $row2['invoice_total'] = max(0.0, (float) (parse_money(input('invoice_total2', '')) ?? 0));
                $row2['paid_now'] = max(0.0, (float) (parse_money(input('paid_now2', '')) ?? 0));
                $chosen = (string) input('payment', '');
                if ($chosen === 'full' && $row2['paid_now'] <= 0) {
                    $row2['paid_now'] = $row2['invoice_total'];
                }
                $row2['payment'] = sale_payment_from($chosen, $row2['paid_now'], $row2['invoice_total'], $row2['outcome']);
                if ($chosen === 'none' && $row2['paid_now'] <= 0) {
                    $row2['payment'] = 'none';
                }
                // 12 Nov 2026: the second class can have its own next-term class too ("Also sold next term for the second class")
                $row2['next_invoice'] = max(0.0, (float) (parse_money(input('next_invoice2', '')) ?? 0));
                $row2['next_paid'] = min(max(0.0, (float) (parse_money(input('next_paid2', '')) ?? 0)), $row2['next_invoice']);
                if (!(int) input('next_programme_id2', 0)) {
                    $row2['next_invoice'] = 0;
                    $row2['next_paid'] = 0;
                }
                $done = array_merge($done, sales_enrol_and_invoice($row2));
                $done = array_merge($done, function_exists('sales_next_term_enrol') ? sales_next_term_enrol($row2, true, '2') : []);
                $id2 = Db::insert('sales', $row2 + ['created_by' => Auth::id()]);
                $second = $row2;
            }
        }
        // 16 Nov 2026 (Matt): a payment link to pay later puts a chase tag on the account (comes off when the invoice is paid)
        if ($row['family_id'] && ($row['payment'] === 'link' || ($second && $second['payment'] === 'link')) && function_exists('tag_add')) {
            tag_add('family', (int) $row['family_id'], SALE_LINK_TAG);
        }
        if ($row['family_id']) {
            $bits = array_filter([
                SALE_OUTCOMES[$row['outcome']],
                $row['child_name'],
                $row['class_label'],
                $row['invoice_total'] > 0 ? money($row['paid_now']) . ' paid of ' . money($row['invoice_total']) : null,
                $row['payment'] === 'link' ? 'payment link sent' . ($row['link_due_on'] ? ' (due ' . fdate($row['link_due_on']) . ')' : '') : null,
                $row['payment'] === 'cash' ? 'paying cash in person' . ($row['link_due_on'] ? ' (due ' . fdate($row['link_due_on']) . ')' : '') : null,
                $statusChange ? 'status ' . $statusChange : null,
                $second ? 'also ' . $second['class_label'] . ($second['invoice_total'] > 0 ? ' (' . money($second['paid_now']) . ' paid of ' . money($second['invoice_total']) . ')' : '') : null,
                $row['note'],
            ]);
            Db::insert('notes', [
                'related_type' => 'family', 'related_id' => $row['family_id'], 'author_name' => $row['seller'],
                'body' => 'Sale logged by ' . $row['seller'] . ': ' . implode(' · ', $bits),
            ]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('sale_logged', 'family', $row['family_id'], ['sale_id' => $id, 'seller' => $row['seller'], 'outcome' => $row['outcome']]);
    flash(($second ? '2 sales logged (both classes) for ' : 'Sale logged for ') . $row['seller'] . '.' . ($done ? ' ' . implode(' ', $done) : '') . ($statusChange ? ' Family status: ' . $statusChange . '.' : ''), str_contains(implode(' ', $done), 'not enrolled') ? 'bad' : 'ok');
    redirect('/sales?week=' . sales_monday($row['sale_date']));
}

/** POST /sales/{id} */
function sales_update(int $id): void
{
    Auth::require();
    $sale = Db::one('SELECT * FROM sales WHERE id = ?', [$id]) ?? not_found();
    [$row, $error] = sales_form_input();
    if ($error) {
        flash($error, 'bad');
        redirect("/sales/$id/edit");
    }
    // Class added to a sale that didn't have one: put the child in the class (and raise the invoice) now.
    $enrolMsgs = [];
    if (!$sale['programme_id'] && $row['programme_id'] && $row['family_id'] && $row['child_id'] && in_array($row['outcome'], ['converted', 'trial'], true)) {
        $_POST['enrol'] = '1';
        $enrolMsgs = sales_enrol_and_invoice($row);
    }
    // Next term's class picked under "Also sold next term" (salesnext.php)
    $enrolMsgs = array_merge($enrolMsgs, function_exists('sales_next_term_enrol') ? sales_next_term_enrol($row, false) : []);
    $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($row)));
    Db::run("UPDATE sales SET $sets, updated_at = NOW() WHERE id = ?", [...array_values($row), $id]);
    if (!empty($row['family_id']) && $row['payment'] !== 'link') { sales_link_tag_clear((int) $row['family_id']); }
    // 16 Nov 2026 (Matt): marking a sale as paid in Edit also records the money on its invoice, so the two can't drift apart
    $syncMsg = '';
    if (!empty($sale['invoice_id']) && function_exists('invoice_apply_payment_change')) {
        $inv = Db::one('SELECT * FROM invoices WHERE id = ?', [(int) $sale['invoice_id']]);
        if ($inv && $inv['status'] !== 'void') {
            $owedInv = round((float) $inv['total'] - (float) $inv['paid_amount'], 2);
            // Only when this edit marks more as paid (or switches to full payment), never just for saving other changes
            $target = $row['payment'] === 'full' ? max((float) $row['paid_now'], (float) $row['invoice_total']) : (float) $row['paid_now'];
            $raised = $target > (float) $sale['paid_now'] + 0.004 || ($row['payment'] === 'full' && $sale['payment'] !== 'full');
            $extra = round(min($target - (float) $inv['paid_amount'], $owedInv), 2);
            if ($raised && $extra > 0.004) {
                $m = (string) input('pay_method', $row['payment'] === 'cash' ? 'CASH' : 'CARD');
                $m = isset(SALE_PAY_METHODS[$m]) ? $m : 'CARD';
                $who = (string) (Db::value('SELECT name FROM users WHERE id = ?', [Auth::id()]) ?: 'Ops');
                Db::insert('invoice_payments', ['invoice_id' => (int) $inv['id'], 'amount' => $extra, 'paid_on' => date('Y-m-d'), 'method' => $m,
                    'note' => 'Marked paid on the Sales tracker by ' . $who, 'user_id' => Auth::id()]);
                invoice_apply_payment_change((int) $inv['id'], $extra);
                if (function_exists('dd_failures_paid')) { dd_failures_paid((int) $inv['id'], $extra, date('Y-m-d')); }
                $syncMsg = ' ' . money($extra) . ' recorded on invoice #' . (int) $inv['id'] . '.';
                audit('payment_recorded', 'invoice', (int) $inv['id'], ['amount' => $extra, 'via' => 'sale_edit', 'sale_id' => $id]);
            }
        }
    }
    // A trial that didn't convert: take the trial place out of the class.
    if (in_array($row['outcome'], ['failed_trial', 'lost'], true) && $row['child_id'] && $row['programme_id']) {
        $tr = Db::one("SELECT id FROM enrolments WHERE child_id = ? AND programme_id = ? AND status = 'active' AND trial = 1", [$row['child_id'], $row['programme_id']]);
        if ($tr) {
            Db::run("UPDATE enrolments SET status = 'left', left_on = ?, left_reason = 'Failed trial' WHERE id = ?", [date('Y-m-d'), $tr['id']]);
            enrolment_note((int) $row['child_id'], 'Trial place removed: sale marked ' . SALE_OUTCOMES[$row['outcome']] . '.');
        }
    }
    audit('sale_updated', 'family', $row['family_id'], ['sale_id' => $id]);
    flash('Sale updated.' . ($enrolMsgs ? ' ' . implode(' ', $enrolMsgs) : '') . $syncMsg);
    redirect('/sales?week=' . sales_monday($row['sale_date']));
}

/** POST /sales/{id}/paid — the payment link has been paid: mark everything as taken. */
function sales_mark_paid(int $id): void
{
    Auth::require();
    Db::one('SELECT id FROM sales WHERE id = ?', [$id]) ?? not_found();
    // 9 Nov 2026: the waiting list shows one line per family, so its Paid button closes all of that family's links
    $ids = array_values(array_unique(array_merge([$id], array_map('intval', (array) input('also', [])))));
    $recorded = 0.0;
    foreach ($ids as $sid) {
    $sale = Db::one('SELECT * FROM sales WHERE id = ?', [$sid]);
    if (!$sale) {
        continue;
    }
    $inv = $sale['invoice_id'] ? Db::one('SELECT * FROM invoices WHERE id = ?', [$sale['invoice_id']]) : null;
    $owed = $inv && $inv['status'] !== 'void' ? round((float) $inv['total'] - (float) $inv['paid_amount'], 2) : 0.0;
    if ($owed > 0) {
        $method = (string) input('method', 'CARD');
        Db::insert('invoice_payments', [
            'invoice_id' => $inv['id'], 'amount' => $owed, 'paid_on' => date('Y-m-d'),
            'method' => isset(SALE_PAY_METHODS[$method]) ? $method : 'CARD',
            'note' => 'Payment link paid (sale by ' . $sale['seller'] . ')', 'user_id' => Auth::id(),
        ]);
        invoice_apply_payment_change((int) $inv['id'], $owed);
        dd_failures_paid((int) $inv['id'], $owed, date('Y-m-d'));
        $recorded += $owed;
    }
    Db::run(
        // 12 Nov 2026: only this term's payment. Next term's invoice is separate and is paid (and counted) on its own.
        "UPDATE sales SET paid_now = GREATEST(paid_now, invoice_total), payment = 'full', updated_at = NOW() WHERE id = ?",
        [$sid]
    );
    audit('sale_paid', 'family', $sale['family_id'] ? (int) $sale['family_id'] : null, ['sale_id' => $sid]);
    if ($sale['family_id']) { sales_link_tag_clear((int) $sale['family_id']); }
    }
    flash('Marked as paid in full' . (count($ids) > 1 ? ' (' . count($ids) . ' sales)' : '') . '.' . ($recorded > 0 ? ' ' . money($recorded) . ' recorded on the invoice' . (count($ids) > 1 ? 's' : '') . '.' : ''));
    $back = (string) input('back', '');
    redirect(str_starts_with($back, '/sales') ? $back : '/sales');
}

/** POST /sales/{id}/delete */
function sales_delete(int $id): void
{
    Auth::require();
    $sale = Db::one('SELECT * FROM sales WHERE id = ?', [$id]) ?? not_found();
    Db::run('DELETE FROM sales WHERE id = ?', [$id]);
    audit('sale_deleted', 'family', $sale['family_id'] ? (int) $sale['family_id'] : null, ['sale' => $sale]);
    flash('Sale deleted.');
    redirect('/sales?week=' . sales_monday($sale['sale_date']));
}

/* ---------- Import from the Sales Master "Sales Tracker" tab ---------- */

/** Pull the sales rows out of a CSV download (or paste) of the Sales Tracker tab. */
function sales_parse_tracker(string $raw): array
{
    $raw = str_replace("\r\n", "\n", $raw);
    $lines = array_filter(explode("\n", $raw), fn($l) => trim($l) !== '');
    $out = [];
    $today = new DateTimeImmutable('today');
    $m = fn(string $v) => (float) (parse_money($v) ?? 0);
    $weekDate = '';
    foreach ($lines as $line) {
        $c = str_getcsv($line, str_contains($line, "\t") ? "\t" : ',');
        $c = array_map(fn($v) => trim((string) $v), $c);
        if (!preg_match('/^\d{3,6}$/', $c[0] ?? '')) {
            // Week headings ("WEEK, 28/09" or ", 30/03/2026") date the rows under them that have no date.
            if (preg_match('#^\d{1,2}/\d{1,2}(/\d{2,4})?$#', $c[1] ?? '')) {
                $weekDate = $c[1];
            }
            continue;
        }
        // Date is dd/mm (sometimes dd/mm/yyyy), usually column F, now and then pushed into G.
        $isDate = fn(string $v) => (bool) preg_match('#^\d{1,2}/\d{1,2}(/\d{2,4})?$#', $v);
        $dateRaw = $isDate($c[5] ?? '') ? $c[5] : ($isDate($c[6] ?? '') ? $c[6] : $weekDate);
        if ($dateRaw === '') {
            continue;
        }
        $p = explode('/', $dateRaw);
        $day = (int) $p[0];
        $mon = (int) $p[1];
        $year = isset($p[2]) && $p[2] !== '' ? (int) (strlen($p[2]) === 2 ? '20' . $p[2] : $p[2]) : (int) $today->format('Y');
        if (!checkdate($mon, $day, $year)) {
            continue;
        }
        $d = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $mon, $day));
        if (!isset($p[2]) && $d > $today->modify('+14 days')) {
            $d = $d->modify('-1 year');
        }
        $status = strtolower($c[9] ?? '');
        $action = strtolower($c[10] ?? '');
        $payStatus = strtolower($c[18] ?? '');
        $outcome = match (true) {
            $status === 'lost' => 'lost',
            $action === 'failed trial' || $payStatus === 'failed trial' => 'failed_trial',
            $action === 'pending' && str_contains($status, 'trial') => 'trial',
            default => 'converted',
        };
        $paid = $m($c[12] ?? '');
        $total = $m($c[13] ?? '');
        $payment = match (true) {
            $outcome !== 'converted' && $paid <= 0.01 => 'none',
            in_array($payStatus, ['paid', 'cash'], true) => 'full',
            $payStatus === 'partial' => 'part',
            $status === 'links sent' || in_array($payStatus, ['owing', 'scheduled'], true) => 'link',
            default => sale_payment_from('', $paid, $total, $outcome),
        };
        if ($payment === 'full' && $total > 0 && $paid < $total) {
            $paid = $total; // marked Paid / cash in the sheet
        }
        $seller = $c[17] ?? '';
        $seller = preg_match('/^olly$/i', $seller) ? 'Olly' : ($seller !== '' ? ucfirst(strtolower($seller)) : '');
        $row = [
            'cs_ref' => (int) $c[0],
            'child_name' => mb_substr($c[1] ?? '', 0, 190),
            'parent_name' => mb_substr($c[2] ?? '', 0, 190),
            'sale_date' => $d->format('Y-m-d'),
            'class_label' => mb_substr($c[7] ?? '', 0, 80),
            'source' => mb_substr($c[8] ?? '', 0, 40),
            'outcome' => $outcome,
            'payment' => $payment,
            'membership' => mb_substr($c[11] ?? '', 0, 40),
            'paid_now' => $paid > 0.01 ? $paid : 0.0,
            'invoice_total' => $total,
            'next_paid' => $m($c[14] ?? ''),
            'next_invoice' => $m($c[15] ?? ''),
            'audit_ok' => match (strtolower($c[16] ?? '')) { 'yes' => 'yes', 'no' => 'no', 'n/a' => 'na', default => null },
            'seller' => $seller,
            'sheet_status' => trim(($c[9] ?? '') . ' / ' . ($c[10] ?? '') . ' / ' . ($c[18] ?? ''), ' /'),
        ];
        $row['import_key'] = 'st:' . substr(sha1($row['cs_ref'] . '|' . strtolower($row['child_name']) . '|' . $row['sale_date'] . '|' . strtolower($row['class_label'])), 0, 40);
        $out[] = $row;
    }
    return $out;
}

/** GET /sales/import */
function sales_import_page(): void
{
    Auth::requireAdmin();
    render('sales/import', ['rows' => null, 'title' => 'Import sales']);
}

/** POST /sales/import — preview. */
function sales_import_preview(): void
{
    Auth::requireAdmin();
    $raw = (string) ($_POST['sheet'] ?? '');
    if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
        $raw = (string) file_get_contents($_FILES['file']['tmp_name']);
    }
    $rows = $raw !== '' ? sales_parse_tracker(mb_substr($raw, 0, 2000000)) : [];
    if (!$rows) {
        flash($raw === '' ? 'Choose the CSV file (or paste the tab) first.' : 'No sales rows found. Each row needs the CS ref in column A and the date in column F.', 'bad');
        redirect('/sales/import');
    }
    foreach ($rows as &$r) {
        $r['exists'] = (bool) Db::value('SELECT id FROM sales WHERE import_key = ?', [$r['import_key']]);
        $r['family_id'] = (int) Db::value('SELECT id FROM families WHERE legacy_id = ?', [$r['cs_ref']]) ?: null;
    }
    unset($r);
    render('sales/import', ['rows' => $rows, 'title' => 'Import sales']);
}

/** POST /sales/import/confirm */
function sales_import_confirm(): void
{
    Auth::requireAdmin();
    $added = 0;
    $skipped = 0;
    $fields = ['cs_ref', 'child_name', 'parent_name', 'sale_date', 'class_label', 'source', 'outcome', 'payment', 'membership',
        'paid_now', 'invoice_total', 'next_paid', 'next_invoice', 'audit_ok', 'seller', 'import_key'];
    foreach ((array) ($_POST['r'] ?? []) as $item) {
        if (!is_array($item) || ($item['use'] ?? '') !== '1') {
            continue;
        }
        $r = json_decode((string) ($item['json'] ?? ''), true);
        if (!is_array($r) || !valid_date((string) ($r['sale_date'] ?? '')) || trim((string) ($r['seller'] ?? '')) === ''
            || !isset(SALE_OUTCOMES[$r['outcome'] ?? ''], SALE_PAYMENTS[$r['payment'] ?? ''])
            || Db::value('SELECT id FROM sales WHERE import_key = ?', [(string) ($r['import_key'] ?? '')])) {
            $skipped++;
            continue;
        }
        $row = [];
        foreach ($fields as $f) {
            $row[$f] = $r[$f] ?? null;
        }
        foreach (['paid_now', 'invoice_total', 'next_paid', 'next_invoice'] as $f) {
            $row[$f] = max(0, (float) $row[$f]);
        }
        foreach (['child_name', 'parent_name', 'class_label', 'source', 'membership'] as $f) {
            $row[$f] = $row[$f] !== null && $row[$f] !== '' ? mb_substr((string) $row[$f], 0, $f === 'class_label' ? 80 : ($f === 'source' || $f === 'membership' ? 40 : 190)) : null;
        }
        $row['seller'] = mb_substr((string) $row['seller'], 0, 60);
        $row['cs_ref'] = $row['cs_ref'] ? (int) $row['cs_ref'] : null;
        $row['family_id'] = $row['cs_ref'] ? ((int) Db::value('SELECT id FROM families WHERE legacy_id = ?', [$row['cs_ref']]) ?: null) : null;
        if ($row['family_id'] && $row['child_name']) {
            $first = strtok((string) $row['child_name'], ' ');
            $row['child_id'] = (int) Db::value('SELECT id FROM children WHERE family_id = ? AND LOWER(first_name) = LOWER(?) LIMIT 1', [$row['family_id'], $first]) ?: null;
        }
        $row['note'] = 'Imported from Sales Master';
        $row['created_by'] = Auth::id();
        Db::insert('sales', $row);
        $added++;
    }
    audit('sales_imported', null, null, ['added' => $added, 'skipped' => $skipped]);
    flash("$added " . ($added === 1 ? 'sale' : 'sales') . ' imported' . ($skipped ? ", $skipped skipped (already in Ops, no salesperson or bad date)" : '') . '.', $added ? 'ok' : 'bad');
    redirect('/sales');
}

/** Tag put on a family when a payment link is sent from Log a sale (16 Nov 2026). */
const SALE_LINK_TAG = 'PAYMENT LINK SENT';

/** Take the payment-link tag off once none of the family's sales is still waiting on a link. */
function sales_link_tag_clear(int $familyId): void
{
    if (!$familyId) {
        return;
    }
    $waiting = (int) Db::value("SELECT COUNT(*) FROM sales WHERE family_id = ? AND payment = 'link'", [$familyId]);
    if ($waiting) {
        return;
    }
    $tid = Db::value('SELECT id FROM tags WHERE name = ?', [SALE_LINK_TAG]);
    if ($tid && Db::value("SELECT COUNT(*) FROM taggings WHERE tag_id = ? AND related_type = 'family' AND related_id = ?", [$tid, $familyId])) {
        Db::run("DELETE FROM taggings WHERE tag_id = ? AND related_type = 'family' AND related_id = ?", [$tid, $familyId]);
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $familyId, 'author_name' => 'Ops (automatic)', 'body' => 'Tag removed: ' . SALE_LINK_TAG . ' (payment link paid).']);
    }
}
