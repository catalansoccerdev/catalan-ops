<?php
declare(strict_types=1);

/* Invoices: list, raise, edit, record payments, void. */

const PAY_METHODS = ['DIRECT_DEBIT' => 'Direct Debit', 'CARD' => 'Card', 'BACS' => 'Bank transfer', 'CASH' => 'Cash'];
const INVOICE_STATUSES = ['not_paid' => 'Not paid', 'part_paid' => 'Part paid', 'paid' => 'Paid', 'void' => 'Void'];

function method_label(?string $m): string
{
    return $m ? (PAY_METHODS[$m] ?? ucwords(strtolower(str_replace('_', ' ', $m)))) : '';
}

/** Parse "£1,234.50" / "1234.5" into a 2dp float, or null if not a number. */
function parse_money(mixed $v): ?float
{
    $s = str_replace([',', '£', ' '], '', trim((string) $v));
    if ($s === '' || !preg_match('/^-?\d+(\.\d{1,2})?$/', $s)) {
        return null;
    }
    return round((float) $s, 2);
}

function valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('!Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

/** Work out status from the amounts. A void invoice stays void. */
function invoice_status_for(float $total, float $paid, string $current = ''): string
{
    if ($current === 'void') {
        return 'void';
    }
    if ($paid <= 0) {
        return $total <= 0 ? 'paid' : 'not_paid';
    }
    return $paid + 0.005 >= $total ? 'paid' : 'part_paid';
}

/** Re-sync paid_amount / status / paid_on after payments change. $delta is the change in money received. */
function invoice_apply_payment_change(int $invoiceId, float $delta): void
{
    $inv = Db::one('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
    $paid = round(max(0, (float) $inv['paid_amount'] + $delta), 2);
    $lastPaid = Db::value('SELECT MAX(paid_on) FROM invoice_payments WHERE invoice_id = ?', [$invoiceId]);
    Db::run(
        'UPDATE invoices SET paid_amount = ?, status = ?, paid_on = ?, updated_at = NOW() WHERE id = ?',
        [$paid, invoice_status_for((float) $inv['total'], $paid, $inv['status']), $paid > 0 ? ($lastPaid ?: $inv['paid_on']) : null, $invoiceId]
    );
    // 13 Nov 2026: every payment ticked off (or taken off) leaves a note on the family's account
    invoice_payment_note($inv, $delta, $paid);
    // 16 Nov 2026: keep the sale that raised this invoice in step (Sales tracker "Link sent" → "Full payment")
    invoice_sync_sales($inv, $paid);
}

/** The Sales tracker line(s) for this invoice follow what's actually been paid on it. Never stops the payment. */
function invoice_sync_sales(array $inv, float $paidAfter): void
{
    try {
        $total = (float) $inv['total'];
        foreach (Db::all('SELECT id, family_id, payment, invoice_total, paid_now FROM sales WHERE invoice_id = ?', [(int) $inv['id']]) as $s) {
            $paidNow = round(min((float) $s['invoice_total'] > 0 ? (float) $s['invoice_total'] : $total, $paidAfter), 2);
            if ($paidAfter >= $total - 0.004 && $total > 0) {
                $pay = 'full';
            } elseif ($paidAfter > 0.004) {
                $pay = 'part';
            } else {
                $pay = in_array($s['payment'], ['full', 'part'], true) ? 'link' : $s['payment'];
            }
            if ($pay !== $s['payment'] || abs($paidNow - (float) $s['paid_now']) > 0.004) {
                Db::run('UPDATE sales SET payment = ?, paid_now = ?, updated_at = NOW() WHERE id = ?', [$pay, $paidNow, $s['id']]);
            }
            if ($pay !== 'link' && $s['family_id'] && function_exists('sales_link_tag_clear')) {
                sales_link_tag_clear((int) $s['family_id']);
            }
        }
    } catch (Throwable) {
        // the sale line is secondary: never block the payment
    }
}

/** Note on the family's account for a payment recorded or removed on one of their invoices. Never stops the payment. */
function invoice_payment_note(array $inv, float $delta, float $paidAfter): void
{
    try {
        if (abs($delta) < 0.005 || empty($inv['family_id']) || !empty($GLOBALS['invoice_note_quiet'])) { // quiet: the caller writes its own note
            return;
        }
        $what = (string) (Db::value('SELECT name FROM programmes WHERE id = ?', [(int) ($inv['programme_id'] ?? 0)]) ?: ($inv['description'] ?? '') ?: 'Invoice');
        $owed = round((float) $inv['total'] - $paidAfter, 2);
        $left = $owed <= 0.004 ? 'now paid in full' : money($owed) . ' still owed';
        $user = class_exists('Auth') ? Auth::user() : null;
        $who = $user['name'] ?? 'Ops (automatic)';
        if ($delta > 0) {
            $p = Db::one('SELECT * FROM invoice_payments WHERE invoice_id = ? ORDER BY id DESC LIMIT 1', [(int) $inv['id']]);
            $how = $p && $p['method'] ? ' by ' . method_label($p['method']) : '';
            $extra = $p && trim((string) $p['note']) !== '' ? ' (' . trim((string) $p['note']) . ')' : '';
            $on = $p && $p['paid_on'] && $p['paid_on'] !== date('Y-m-d') ? ', received ' . fdate($p['paid_on']) : '';
            // Direct Debits read as "Direct Debit collected" so they stand out on the account
            $lead = $p && $p['method'] === 'DIRECT_DEBIT' ? 'Direct Debit collected: ' . money($delta) : 'Payment recorded: ' . money($delta) . $how;
            $body = $lead . ' on invoice #' . (int) $inv['id'] . ' (' . $what . ')' . $on . $extra . '. Invoice ' . $left . '.';
        } else {
            $body = 'Payment taken off: ' . money(-$delta) . ' removed from invoice #' . (int) $inv['id'] . ' (' . $what . '). Invoice ' . $left . '.';
        }
        Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $inv['family_id'], 'author_name' => $who, 'body' => mb_substr($body, 0, 2000)]);
    } catch (Throwable) {
        // a missing note must never stop a payment being recorded
    }
}

function invoice_or_404(int $id): array
{
    return Db::one(
        "SELECT i.*, f.name AS family, f.dd_status, f.phone, p.name AS programme,
                c.id AS child_id, CONCAT(c.first_name, ' ', COALESCE(c.last_name, '')) AS child
         FROM invoices i
         LEFT JOIN families f ON f.id = i.family_id
         LEFT JOIN programmes p ON p.id = i.programme_id
         LEFT JOIN enrolments e ON e.id = i.enrolment_id
         LEFT JOIN children c ON c.id = e.child_id
         WHERE i.id = ?",
        [$id]
    ) ?? not_found();
}

/** Create an invoice. Used by the invoice form and by "Add child". Returns the new id. */
function invoice_create(array $d): int
{
    $total = round((float) $d['total'], 2);
    $id = Db::insert('invoices', [
        'family_id' => $d['family_id'],
        'programme_id' => $d['programme_id'] ?: null,
        'enrolment_id' => $d['enrolment_id'] ?: null,
        'description' => $d['description'] ?: null,
        'total' => $total,
        'paid_amount' => 0,
        'status' => invoice_status_for($total, 0),
        'method' => $d['method'] ?: null,
        'issued_on' => $d['issued_on'] ?: date('Y-m-d'),
        'notes' => $d['notes'] ?: null,
    ]);
    audit('invoice_created', 'invoice', $id, ['family_id' => $d['family_id'], 'total' => $total]);
    return $id;
}

/* ---------- List ---------- */

/**
 * One-click "pays by" filters on the invoice list (5 Nov 2026), from the family's payment references
 * (same rules as the DD upload file): R/C = RC tag, card toggle or a Recurring Card status.
 */
function invoice_paytype_filters(): array
{
    $kind = fn(string $k) => "EXISTS (SELECT 1 FROM taggings ptg JOIN tags pt ON pt.id = ptg.tag_id WHERE ptg.related_type = 'family' AND ptg.related_id = i.family_id AND pt.kind = '$k')";
    return [
        'rc' => ['R/C', '(' . $kind('rc') . " OR f.pays_card = 1 OR f.membership_status LIKE '%Recurring Card%')"],
        'oo' => ['One-offs', $kind('oo')],
        'full' => ['Full terms', $kind('full')],
        'split' => ['Pay in 3s', $kind('split')],
    ];
}

function invoices_index(): void
{
    Auth::require();
    $q = (string) input('q', '');
    $status = (string) input('status', '');
    $method = (string) input('method', '');
    // Without full finance access, the list is limited to unpaid and part-paid invoices.
    $finance = Auth::canSeeFinance();
    if (!$finance && !in_array($status, ['not_paid', 'part_paid'], true)) {
        $status = 'not_paid';
    }
    [$offset, $per, $page] = paging(50);
    $where = ['1=1'];
    $params = [];
    if (isset(INVOICE_STATUSES[$status])) {
        $where[] = 'i.status = ?';
        $params[] = $status;
    }
    if (isset(PAY_METHODS[$method])) {
        $where[] = 'i.method = ?';
        $params[] = $method;
    }
    $payTypes = invoice_paytype_filters();
    $ptype = (string) input('ptype', '');
    if (!isset($payTypes[$ptype])) {
        $ptype = '';
    }
    if ($ptype !== '') {
        $where[] = $payTypes[$ptype][1];
    }
    if ($q !== '') {
        $where[] = '(f.name LIKE ? OR p.name LIKE ? OR i.description LIKE ? OR i.notes LIKE ?)';
        array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
    }
    $w = implode(' AND ', $where);
    $from = 'FROM invoices i LEFT JOIN families f ON f.id = i.family_id LEFT JOIN programmes p ON p.id = i.programme_id';
    // Counts for the status buttons, within the search and method filters (not the status filter itself).
    $countWhere = $where;
    $countParams = $params;
    if (isset(INVOICE_STATUSES[$status])) {
        array_splice($countWhere, 1, 1);
        array_shift($countParams);
    }
    // Paid invoices go back years, so "Paid" shows this calendar year only unless "all years" is chosen.
    $allYears = input('all_years') === '1';
    $yearStart = date('Y') . '-01-01';
    $statusCounts = array_fill_keys(array_keys(INVOICE_STATUSES), 0);
    $allCount = 0;
    foreach (Db::all("SELECT i.status, COUNT(*) AS n, SUM(i.issued_on >= ?) AS n_year $from WHERE " . implode(' AND ', $countWhere) . ' GROUP BY i.status', [$yearStart, ...$countParams]) as $r) {
        $statusCounts[$r['status']] = (int) ($r['status'] === 'paid' && !$allYears ? $r['n_year'] : $r['n']);
        $allCount += (int) $r['n'];
    }
    if ($status === 'paid' && !$allYears) {
        $where[] = 'i.issued_on >= ?';
        $params[] = $yearStart;
        $w = implode(' AND ', $where);
    }
    // Counts for the "pays by" buttons, within everything else that's filtered
    $pWhere = array_values(array_filter($where, fn($x) => $ptype === '' || $x !== $payTypes[$ptype][1]));
    $ptypeCounts = [];
    foreach ($payTypes as $k => [$label, $sql]) {
        $ptypeCounts[$k] = (int) Db::value("SELECT COUNT(*) $from WHERE " . implode(' AND ', array_merge($pWhere, [$sql])), $params);
    }
    $total = (int) Db::value("SELECT COUNT(*) $from WHERE $w", $params);
    $rows = Db::all(
        "SELECT i.*, f.name AS family, COALESCE(p.name, i.description, i.notes) AS what $from
         WHERE $w ORDER BY i.issued_on DESC, i.id DESC LIMIT $per OFFSET $offset",
        $params
    );
    render('invoices/index', compact('rows', 'total', 'per', 'page', 'q', 'status', 'method', 'statusCounts', 'allCount', 'allYears', 'finance', 'ptype', 'payTypes', 'ptypeCounts') + ['title' => 'Invoices', 'year' => date('Y')]);
}

/* ---------- Raise ---------- */

/** The family's current class places, for the "what is this invoice for" dropdown. */
function family_enrolment_options(int $familyId): array
{
    return Db::all(
        "SELECT e.id, e.programme_id, p.name AS programme, p.price, p.status,
                CONCAT(c.first_name, ' ', COALESCE(c.last_name, '')) AS child
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
         WHERE (e.family_id = ? OR c.family_id = ?) AND e.status = 'active' AND p.archived = 0 AND p.status IN ('live','pending')
         ORDER BY p.status = 'live' DESC, c.first_name",
        [$familyId, $familyId]
    );
}

function invoices_new(): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [(int) input('family', 0)]) ?? not_found();
    $options = family_enrolment_options((int) $family['id']);
    $enrolmentId = (int) input('enrolment', 0);
    $sel = null;
    foreach ($options as $o) {
        if ((int) $o['id'] === $enrolmentId) {
            $sel = $o;
        }
    }
    render('invoices/form', [
        'family' => $family, 'options' => $options, 'errors' => [], 'mode' => 'new',
        'inv' => [
            'enrolment_id' => $sel['id'] ?? '', 'description' => '', 'total' => $sel && $sel['price'] !== null ? number_format((float) $sel['price'], 2, '.', '') : '',
            'issued_on' => date('Y-m-d'), 'method' => $family['dd_status'] === 'DD' ? 'DIRECT_DEBIT' : '', 'notes' => '', 'paid_now' => '',
        ],
        'title' => 'New invoice · ' . $family['name'],
    ]);
}

/** Validate the invoice form. */
function invoice_form_input(array $options): array
{
    $d = [
        'enrolment_id' => (int) input('enrolment_id', 0),
        'description' => mb_substr((string) input('description', ''), 0, 255),
        'total' => (string) input('total', ''),
        'issued_on' => (string) input('issued_on', ''),
        'method' => (string) input('method', ''),
        'notes' => mb_substr((string) input('notes', ''), 0, 5000),
        'paid_now' => (string) input('paid_now', ''),
    ];
    $e = [];
    $d['programme_id'] = null;
    if ($d['enrolment_id']) {
        $match = array_values(array_filter($options, fn($o) => (int) $o['id'] === $d['enrolment_id']));
        if ($match) {
            $d['programme_id'] = (int) $match[0]['programme_id'];
        } else {
            $e['enrolment_id'] = 'Pick one of the listed classes.';
        }
    } elseif ($d['description'] === '') {
        $e['description'] = 'Pick a class, or say what the invoice is for.';
    }
    $total = parse_money($d['total']);
    if ($total === null || $total < 0) {
        $e['total'] = 'Enter an amount, e.g. 120 or 120.00.';
    }
    if (!valid_date($d['issued_on'])) {
        $e['issued_on'] = 'Enter a date.';
    }
    if ($d['method'] !== '' && !isset(PAY_METHODS[$d['method']])) {
        $d['method'] = '';
    }
    $paidNow = $d['paid_now'] === '' ? 0.0 : parse_money($d['paid_now']);
    if ($paidNow === null || $paidNow < 0) {
        $e['paid_now'] = 'Enter an amount, or leave it blank.';
    } elseif ($total !== null && $paidNow > $total) {
        $e['paid_now'] = 'That\'s more than the invoice total.';
    }
    return [$d, $e, $total, $paidNow];
}

function invoices_create(): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [(int) input('family_id', 0)]) ?? not_found();
    $options = family_enrolment_options((int) $family['id']);
    [$d, $errors, $total, $paidNow] = invoice_form_input($options);
    if ($errors) {
        render('invoices/form', ['family' => $family, 'options' => $options, 'errors' => $errors, 'mode' => 'new',
            'inv' => $d, 'title' => 'New invoice · ' . $family['name']]);
        return;
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $id = invoice_create(['family_id' => $family['id'], 'total' => $total] + $d);
        if ($paidNow > 0) {
            Db::insert('invoice_payments', ['invoice_id' => $id, 'amount' => $paidNow, 'paid_on' => $d['issued_on'],
                'method' => $d['method'] ?: null, 'note' => 'Paid when invoice raised', 'user_id' => Auth::id()]);
            invoice_apply_payment_change($id, $paidNow);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    flash('Invoice raised for ' . money($total) . '.');
    redirect("/invoices/$id");
}

/* ---------- View / edit ---------- */

function invoices_show(int $id): void
{
    Auth::require();
    $inv = invoice_or_404($id);
    $payments = Db::all(
        'SELECT ip.*, u.name AS author FROM invoice_payments ip LEFT JOIN users u ON u.id = ip.user_id
         WHERE ip.invoice_id = ? ORDER BY ip.paid_on DESC, ip.id DESC',
        [$id]
    );
    $recorded = array_sum(array_map(fn($p) => (float) $p['amount'], $payments));
    $before = round((float) $inv['paid_amount'] - $recorded, 2); // paid in 6B before it came to Ops
    $sixb = Db::all('SELECT * FROM invoice_6b_payments WHERE invoice_id = ? ORDER BY n DESC', [$id]);
    $history = Db::all(
        "SELECT a.action, a.details, a.created_at, u.name AS who FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
         WHERE a.entity = 'invoice' AND a.entity_id = ? ORDER BY a.id DESC LIMIT 20",
        [$id]
    );
    $ddFailures = Db::all('SELECT d.*, u.name AS who FROM dd_failures d LEFT JOIN users u ON u.id = d.user_id WHERE d.invoice_id = ? ORDER BY d.id DESC', [$id]);
    $staffUsers = Db::all('SELECT id, name FROM users WHERE active = 1 ORDER BY name');
    render('invoices/show', compact('inv', 'payments', 'before', 'sixb', 'history', 'ddFailures', 'staffUsers') + ['title' => 'Invoice #' . $id]);
}

function invoices_edit(int $id): void
{
    Auth::require();
    $inv = invoice_or_404($id);
    $family = $inv['family_id'] ? Db::one('SELECT * FROM families WHERE id = ?', [$inv['family_id']]) : null;
    $options = $family ? family_enrolment_options((int) $family['id']) : [];
    // Keep the invoice's own class in the list even if that class has finished.
    if ($inv['enrolment_id'] && !array_filter($options, fn($o) => (int) $o['id'] === (int) $inv['enrolment_id'])) {
        $own = Db::one("SELECT e.id, e.programme_id, p.name AS programme, p.price, p.status, CONCAT(c.first_name, ' ', COALESCE(c.last_name, '')) AS child
                        FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id WHERE e.id = ?", [$inv['enrolment_id']]);
        if ($own) {
            array_unshift($options, $own);
        }
    }
    // An imported invoice has its class but no class place: preselect the family's place in that class.
    if (!$inv['enrolment_id'] && $inv['programme_id']) {
        foreach ($options as $o) {
            if ((int) $o['programme_id'] === (int) $inv['programme_id']) {
                $inv['enrolment_id'] = (int) $o['id'];
                break;
            }
        }
    }
    render('invoices/form', [
        'family' => $family, 'options' => $options, 'errors' => [], 'mode' => 'edit',
        'inv' => [
            'id' => $id, 'enrolment_id' => $inv['enrolment_id'] ?? '', 'description' => $inv['description'] ?? ($inv['enrolment_id'] ? '' : ($inv['programme'] ?? '')),
            'total' => number_format((float) $inv['total'], 2, '.', ''), 'issued_on' => $inv['issued_on'] ?? date('Y-m-d'),
            'method' => $inv['method'] ?? '', 'notes' => $inv['notes'] ?? '', 'paid_now' => '',
        ],
        'paid' => (float) $inv['paid_amount'],
        'title' => 'Edit invoice #' . $id,
    ]);
}

function invoices_update(int $id): void
{
    Auth::require();
    $inv = invoice_or_404($id);
    $family = $inv['family_id'] ? Db::one('SELECT * FROM families WHERE id = ?', [$inv['family_id']]) : null;
    $options = $family ? family_enrolment_options((int) $family['id']) : [];
    if ($inv['enrolment_id']) {
        $own = Db::one('SELECT e.id, e.programme_id FROM enrolments e WHERE e.id = ?', [$inv['enrolment_id']]);
        if ($own) {
            $options[] = $own;
        }
    }
    // An imported invoice may have a class but no enrolment; keep its class and treat the description as optional.
    if (!(int) input('enrolment_id', 0) && (string) input('description', '') === '' && $inv['programme_id']) {
        $_POST['description'] = (string) ($inv['programme'] ?? 'Class');
    }
    [$d, $errors, $total] = invoice_form_input($options);
    unset($errors['paid_now']);
    if ($errors) {
        render('invoices/form', ['family' => $family, 'options' => $options, 'errors' => $errors, 'mode' => 'edit',
            'inv' => $d + ['id' => $id], 'paid' => (float) $inv['paid_amount'], 'title' => 'Edit invoice #' . $id]);
        return;
    }
    $programmeId = $d['programme_id'] ?? ($d['enrolment_id'] ? null : $inv['programme_id']);
    if (!$d['enrolment_id'] && $inv['programme_id'] && $d['description'] === (string) $inv['programme']) {
        $d['description'] = $inv['description'];  // the class name was only filled in to satisfy the form
    }
    $new = [
        'enrolment_id' => $d['enrolment_id'] ?: null,
        'programme_id' => $programmeId,
        'description' => $d['description'] ?: null,
        'total' => $total,
        'issued_on' => $d['issued_on'],
        'method' => $d['method'] ?: null,
        'notes' => $d['notes'] ?: null,
    ];
    $changed = [];
    foreach ($new as $k => $v) {
        if ((string) $v !== (string) ($inv[$k] ?? '') && !($k === 'total' && abs((float) $v - (float) $inv['total']) < 0.005)) {
            $changed[$k] = ['from' => $inv[$k], 'to' => $v];
        }
    }
    if (!$changed) {
        flash('Nothing changed.');
        redirect("/invoices/$id");
    }
    $new['status'] = invoice_status_for((float) $total, (float) $inv['paid_amount'], $inv['status']);
    $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($new)));
    Db::run("UPDATE invoices SET $sets, updated_at = NOW() WHERE id = ?", [...array_values($new), $id]);
    audit('invoice_updated', 'invoice', $id, $changed);
    flash('Invoice updated.');
    redirect("/invoices/$id");
}

/* ---------- Payments ---------- */

function invoices_add_payment(int $id): void
{
    Auth::require();
    $inv = invoice_or_404($id);
    $back = (string) input('back', '');
    $to = str_starts_with($back, '/families/') && !str_contains($back, '//') ? $back : "/invoices/$id";
    if ($inv['status'] === 'void') {
        flash('This invoice is void. Restore it before recording a payment.', 'bad');
        redirect($to);
    }
    $owed = round((float) $inv['total'] - (float) $inv['paid_amount'], 2);
    $amount = input('full') === '1' ? $owed : parse_money(input('amount', ''));
    $date = (string) input('paid_on', date('Y-m-d'));
    $method = (string) input('method', '');
    if ($amount === null || $amount <= 0) {
        flash($owed <= 0 ? 'Nothing left to pay on this invoice.' : 'Enter the amount received, e.g. 40 or 40.00.', 'bad');
        redirect($to);
    }
    if (!valid_date($date) || $date > date('Y-m-d')) {
        flash('Enter the date the payment was received (not in the future).', 'bad');
        redirect($to);
    }
    if ($amount > $owed + 0.005 && input('allow_over') !== '1') {
        flash('That\'s ' . money($amount - $owed) . ' more than is owed (' . money($owed) . '). Check the amount.', 'bad');
        redirect($to);
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $pid = Db::insert('invoice_payments', [
            'invoice_id' => $id, 'amount' => $amount, 'paid_on' => $date,
            'method' => isset(PAY_METHODS[$method]) ? $method : ($inv['method'] ?: null),
            'note' => mb_substr((string) input('note', ''), 0, 255) ?: null, 'user_id' => Auth::id(),
        ]);
        invoice_apply_payment_change($id, $amount);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('payment_recorded', 'invoice', $id, ['payment_id' => $pid, 'amount' => $amount, 'paid_on' => $date]);
    dd_failures_paid($id, $amount, $date);
    $after = Db::one('SELECT status, total, paid_amount FROM invoices WHERE id = ?', [$id]);
    flash(money($amount) . ' recorded. ' . ($after['status'] === 'paid' ? 'Invoice is now paid in full.' : money((float) $after['total'] - (float) $after['paid_amount']) . ' still owed.'));
    redirect($to);
}

/** Remove a payment entered by mistake. */
function invoices_remove_payment(int $id, int $paymentId): void
{
    Auth::require();
    $invRow = invoice_or_404($id);
    $p = Db::one('SELECT * FROM invoice_payments WHERE id = ? AND invoice_id = ?', [$paymentId, $id]) ?? not_found();
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        Db::run('DELETE FROM invoice_payments WHERE id = ?', [$paymentId]);
        invoice_apply_payment_change($id, -(float) $p['amount']);
        credit_payment_removed($p, $invRow); // a Credit payment goes back on the family
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('payment_removed', 'invoice', $id, ['amount' => $p['amount'], 'paid_on' => $p['paid_on'], 'method' => $p['method']]);
    flash(money($p['amount']) . ' payment removed.');
    redirect("/invoices/$id");
}

/* ---------- Void / restore ---------- */

function invoices_void(int $id): void
{
    Auth::require();
    $inv = invoice_or_404($id);
    if ($inv['status'] !== 'void') {
        Db::run("UPDATE invoices SET status = 'void', updated_at = NOW() WHERE id = ?", [$id]);
        audit('invoice_voided', 'invoice', $id, ['reason' => mb_substr((string) input('reason', ''), 0, 255), 'was' => $inv['status']]);
        flash('Invoice voided. It no longer counts as owed.');
    }
    redirect("/invoices/$id");
}

function invoices_restore(int $id): void
{
    Auth::require();
    $inv = invoice_or_404($id);
    if ($inv['status'] === 'void') {
        Db::run('UPDATE invoices SET status = ?, updated_at = NOW() WHERE id = ?', [invoice_status_for((float) $inv['total'], (float) $inv['paid_amount']), $id]);
        audit('invoice_restored', 'invoice', $id);
        flash('Invoice restored.');
    }
    redirect("/invoices/$id");
}

/* ---------- PDF (invoice / receipt to email to a customer) ---------- */

/** Business details printed on documents. Override any of them with a 'business' array in config.php. */
function business_details(): array
{
    return array_merge([
        'name' => 'Catalan Soccer',
        'legal_name' => 'Catalan Soccer LLP',
        'address' => 'Redcote Lane, Kirkstall, Leeds LS4 2AW',
        'email' => 'inbox@catalansoccer.com',
        'phone' => '07378 342588',
        'website' => 'catalansoccer.com',
        'ofsted_urn' => '2679623',
    ], (array) config('business', []));
}

function invoice_number(array $inv): string
{
    return 'CS-' . str_pad((string) $inv['id'], 6, '0', STR_PAD_LEFT);
}

/** Build an invoice / receipt PDF. Returns name, bytes, the invoice row and whether it's paid. */
function invoice_pdf_build(int $id): array
{
    $inv = invoice_or_404($id);
    $fam = $inv['family_id'] ? Db::one('SELECT * FROM families WHERE id = ?', [$inv['family_id']]) : null;
    $prog = $inv['programme_id'] ? Db::one('SELECT name, starts_on, ends_on, day_of_week FROM programmes WHERE id = ?', [$inv['programme_id']]) : null;
    $payments = Db::all('SELECT * FROM invoice_payments WHERE invoice_id = ? ORDER BY paid_on, id', [$id]);
    $recorded = array_sum(array_map(fn($p) => (float) $p['amount'], $payments));
    $before = round((float) $inv['paid_amount'] - $recorded, 2);
    $biz = business_details();
    // Invoices imported from 6B aren't tied to one child: find the family's children in that class.
    $players = $inv['child_id'] ? [trim($inv['child'])] : [];
    if (!$players && $inv['programme_id'] && $inv['family_id']) {
        $players = array_map(fn($r) => trim($r['n']), Db::all(
            "SELECT CONCAT(c.first_name, ' ', COALESCE(c.last_name, '')) AS n FROM enrolments e JOIN children c ON c.id = e.child_id
             WHERE e.programme_id = ? AND (e.family_id = ? OR c.family_id = ?) ORDER BY c.first_name",
            [$inv['programme_id'], $inv['family_id'], $inv['family_id']]
        ));
    }
    $playerText = implode(' and ', array_filter([implode(', ', array_slice($players, 0, -1)), end($players) ?: '']));

    $void = $inv['status'] === 'void';
    $paid = !$void && $inv['status'] === 'paid';
    $owed = $void ? 0.0 : max(0, round((float) $inv['total'] - (float) $inv['paid_amount'], 2));
    $docTitle = $void ? 'INVOICE (VOID)' : ($paid ? 'RECEIPT' : 'INVOICE');

    $ink = [17, 24, 39]; $muted = [107, 114, 128]; $brand = [20, 50, 92]; $line = [209, 213, 219];
    $green = [18, 122, 62]; $red = [180, 35, 24]; $amber = [154, 103, 0];
    $L = 50.0; $R = Pdf::W - 50;

    $pdf = new Pdf();
    $pdf->addPage();
    $pdf->rect(0, 0, Pdf::W, 8, $brand);

    // Header: business on the left, document details on the right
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
    $pdf->text($R, 82, 'No. ' . invoice_number($inv), 10, false, $muted, 'R');
    $pdf->text($R, 96, 'Issued ' . (fdate($inv['issued_on']) ?: fdate($inv['created_at'])), 10, false, $muted, 'R');
    if ($paid && $inv['paid_on']) {
        $pdf->text($R, 110, 'Paid ' . fdate($inv['paid_on']), 10, false, $muted, 'R');
    }

    // Billed to
    $y = max($y, 124) + 18;
    $pdf->line($L, $y, $R, $y, $line);
    $y += 22;
    $pdf->text($L, $y, $paid ? 'RECEIVED FROM' : 'BILL TO', 8.5, true, $muted);
    $y += 15;
    if ($fam) {
        $pdf->text($L, $y, $fam['name'], 11.5, true, $ink);
        $y += 15;
        foreach (array_filter([$fam['address1'], $fam['address2'], trim(($fam['city'] ?? '') . ' ' . ($fam['postcode'] ?? '')), $fam['email']]) as $l) {
            $pdf->text($L, $y, $l, 10, false, $ink);
            $y += 13.5;
        }
    }

    // Status stamp on the right
    $stamp = $void ? ['VOID', $muted] : ($paid ? ['PAID IN FULL', $green] : ($inv['status'] === 'part_paid' ? ['PART PAID', $amber] : ['PAYMENT DUE', $red]));
    $sw = Pdf::width($stamp[0], 12, true) + 24;
    $pdf->rect($R - $sw, $y - 50, $sw, 26, [255, 255, 255], $stamp[1]);
    $pdf->text($R - $sw / 2, $y - 32.5, $stamp[0], 12, true, $stamp[1], 'C');

    // Line item table
    $y += 20;
    $pdf->rect($L, $y, $R - $L, 24, [243, 244, 246]);
    $pdf->text($L + 10, $y + 16, 'DESCRIPTION', 8.5, true, $muted);
    $pdf->text($R - 10, $y + 16, 'AMOUNT', 8.5, true, $muted, 'R');
    $y += 42;
    $title = $inv['programme'] ?: ($inv['description'] ?: ($inv['notes'] ?: 'Catalan Soccer'));
    $pdf->text($R - 10, $y, money($inv['total']), 11, true, $ink, 'R');
    $y = $pdf->para($L + 10, $y, $title, $R - $L - 120, 11, true, $ink);
    $details = [];
    if ($players) {
        $details[] = (count($players) > 1 ? 'Players: ' : 'Player: ') . $playerText;
    }
    if ($prog && ($prog['starts_on'] || $prog['ends_on'])) {
        $details[] = 'Dates: ' . trim(fdate($prog['starts_on']) . ' to ' . fdate($prog['ends_on']), ' to');
    }
    if ($inv['description'] && $inv['programme']) {
        $details[] = $inv['description'];
    }
    foreach ($details as $d) {
        $y = $pdf->para($L + 10, $y, $d, $R - $L - 120, 9.5, false, $muted);
    }
    $y += 8;
    $pdf->line($L, $y, $R, $y, $line);

    // Totals
    $y += 22;
    $tx = $R - 200;
    $rows = [['Total', money($inv['total']), false], ['Paid', money($inv['paid_amount']), false]];
    foreach ($rows as [$k, $v]) {
        $pdf->text($tx, $y, $k, 10.5, false, $muted);
        $pdf->text($R - 10, $y, $v, 10.5, false, $ink, 'R');
        $y += 18;
    }
    $pdf->line($tx, $y - 8, $R, $y - 8, $line);
    $y += 8;
    $pdf->text($tx, $y, $void ? 'Balance (void)' : 'Balance due', 12, true, $ink);
    $pdf->text($R - 10, $y, money($owed), 12, true, $owed > 0 ? $red : $green, 'R');

    // Payments received
    $plist = [];
    if ($before > 0.005) {
        $plist[] = [fdate($inv['paid_on']) ?: 'Earlier', method_label($inv['method']) ?: 'Payment received', $before];
    }
    foreach ($payments as $p) {
        $plist[] = [fdate($p['paid_on']), method_label($p['method']) ?: 'Payment', (float) $p['amount']];
    }
    if ($plist) {
        $y += 40;
        $pdf->text($L, $y, 'PAYMENTS RECEIVED', 8.5, true, $muted);
        $y += 8;
        foreach ($plist as [$d, $m, $a]) {
            $y += 17;
            $pdf->text($L + 10, $y, $d, 10, false, $ink);
            $pdf->text($L + 130, $y, $m, 10, false, $ink);
            $pdf->text($R - 10, $y, money($a), 10, false, $ink, 'R');
            $pdf->line($L, $y + 6, $R, $y + 6, [235, 237, 240], 0.5);
        }
    } elseif (!$void && $inv['method']) {
        $y += 40;
        $pdf->text($L, $y, 'Paying by ' . method_label($inv['method']) . '.', 10, false, $muted);
    }

    // Confirmation of enrolment (proof of membership)
    if (!$void && $players && $prog) {
        $y += 42;
        $msg = 'This confirms that ' . $playerText . (count($players) > 1 ? ' are' : ' is') . ' registered with ' . $biz['name'] . ' for ' . $prog['name']
             . ($prog['starts_on'] && $prog['ends_on'] ? ', running ' . fdate($prog['starts_on']) . ' to ' . fdate($prog['ends_on']) : '') . '.';
        $h = count(Pdf::wrap($msg, $R - $L - 30, 10)) * 13.5 + 22;
        $pdf->rect($L, $y - 14, $R - $L, $h, [240, 246, 252]);
        $pdf->para($L + 15, $y + 2, $msg, $R - $L - 30, 10, false, $ink);
    }

    // Footer
    $fy = Pdf::H - 50;
    $pdf->line($L, $fy - 16, $R, $fy - 16, $line);
    $foot = 'Thank you for choosing ' . $biz['name'] . '.' . ($biz['ofsted_urn'] ? ' Ofsted URN ' . $biz['ofsted_urn'] . '.' : '');
    $pdf->text(Pdf::W / 2, $fy, $foot, 9, false, $muted, 'C');
    $pdf->text(Pdf::W / 2, $fy + 13, invoice_number($inv) . ' · generated ' . date('j M Y'), 8, false, [156, 163, 175], 'C');

    $name = preg_replace('/[^A-Za-z0-9-]+/', '-', $biz['name']) . '-' . ($paid ? 'Receipt' : 'Invoice') . '-' . invoice_number($inv) . '.pdf';
    $out = $pdf->output($biz['name'] . ' ' . ucfirst(strtolower($docTitle)) . ' ' . invoice_number($inv));
    return ['name' => $name, 'bytes' => $out, 'inv' => $inv, 'paid' => $paid, 'void' => $void, 'owed' => $owed, 'title' => $docTitle];
}

function invoices_pdf(int $id): void
{
    Auth::require();
    $doc = invoice_pdf_build($id);
    audit('invoice_pdf', 'invoice', $id);
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (input('view') === '1' ? 'inline' : 'attachment') . '; filename="' . $doc['name'] . '"');
    header('Content-Length: ' . strlen($doc['bytes']));
    header('Cache-Control: private, no-store');
    echo $doc['bytes'];
    exit;
}
