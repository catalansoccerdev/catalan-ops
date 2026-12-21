<?php
declare(strict_types=1);

/*
 * Data check (21 Dec 2026, Matt: the "clean data" item on the Ops improvement list). GET /reports/data-check
 * Things to fix, worked out fresh each time the page opens:
 *   ddref      DD references whose number isn't the family's CS number (Smart Debit matches a run line to the family
 *              with that CS number, so the money lands on the wrong account), or the same reference on two families
 *   ddlive     paying by Direct Debit (a DD payment in the last 100 days) but DD status isn't Live
 *   sales      duplicate sales: the same child logged as a new member twice in a term, or as a trial twice within 45 days
 *   campover   camp days paid more than they cost (worked out like the register)
 *   campacct   camp days paid from the family's camp balance but recorded as cash (from before 21 Dec 2026), with a fix button
 *   twoclass   children in two classes on the same day at the same time, in the same term
 *   contact    current members with no phone number or no email address
 *   invoices   Ops invoices whose 'paid' doesn't equal their payments, or whose status doesn't match the amounts
 * Also here: the families search matching DD and other payment references (payref_search_clause, used by family_where).
 * dc_counts() gives the totals for other pages (e.g. a nightly email).
 */

const DC_SECTIONS = [
    'ddref' => 'DD reference doesn\'t match the CS number',
    'ddlive' => 'Paying by Direct Debit but not marked Live DD',
    'sales' => 'Duplicate sales',
    'campover' => 'Camp days paid more than they cost',
    'campacct' => 'Camp days paid from the account but recorded as cash',
    'twoclass' => 'Children in two classes at the same time',
    'invoices' => 'Invoices that don\'t add up',
    'contact' => 'Members with no phone or no email',
];

/** SQL: the child is in a real class now (not a list class like Lapsed Members or New Members). */
function dc_real_class_sql(string $p = 'p'): string
{
    return "$p.type = 'class' AND $p.archived = 0 AND $p.status IN ('live','pending')
        AND $p.name REGEXP '^[[:space:]]*[A-Za-z]{1,3}[0-9]+[[:space:]]*[.]' AND $p.name NOT REGEXP 'laps|new[[:space:]]*member'";
}

/** DD references whose number isn't the family's own CS number, and references held by more than one family. */
function dc_ddref(): array
{
    tag_kinds_ready();
    $rows = Db::all("SELECT f.id, f.name, f.legacy_id, f.membership_status, f.dd_status, t.name AS ref
        FROM taggings tg JOIN tags t ON t.id = tg.tag_id JOIN families f ON f.id = tg.related_id
        WHERE tg.related_type = 'family' AND t.kind = 'dd' ORDER BY f.name");
    $holders = [];
    foreach ($rows as $r) {
        $holders[strtoupper((string) preg_replace('/\s+/', '', (string) $r['ref']))][] = $r;
    }
    $out = [];
    foreach ($rows as $r) {
        $ref = strtoupper((string) preg_replace('/\s+/', '', (string) $r['ref']));
        $why = [];
        if (preg_match('/^[A-H]?CSC?(\d{3,6})$/', $ref, $m) && (int) $m[1] !== (int) $r['legacy_id']) {
            $owner = Db::one('SELECT id, name FROM families WHERE legacy_id = ?', [(int) $m[1]]);
            $why[] = 'The number in it, ' . (int) $m[1] . ', ' . ($owner
                ? 'is the CS number of <a href="/families/' . (int) $owner['id'] . '">' . e($owner['name']) . '</a>: Smart Debit lines for ' . e($ref) . ' go to that family unless the names differ'
                : 'isn\'t anyone\'s CS number') . ($r['legacy_id'] ? '' : '. This family has no CS number');
        }
        $others = array_filter($holders[$ref], fn($h) => (int) $h['id'] !== (int) $r['id']);
        if ($others) {
            $why[] = 'Also on ' . implode(', ', array_map(fn($h) => '<a href="/families/' . (int) $h['id'] . '">' . e($h['name']) . '</a>', $others));
        }
        if ($why) {
            $out[] = $r + ['why' => $why];
        }
    }
    return $out;
}

/** Families paying by Direct Debit lately whose DD status isn't Live (DD). Cancelled DDs and lapsed families are left out. */
function dc_ddlive(): array
{
    return Db::all("SELECT f.id, f.name, f.legacy_id, f.membership_status, f.dd_status, MAX(ip.paid_on) AS last_dd, COUNT(*) AS n
        FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id JOIN families f ON f.id = i.family_id
        WHERE ip.method = 'DIRECT_DEBIT' AND ip.amount > 0 AND ip.paid_on >= CURDATE() - INTERVAL 100 DAY
          AND COALESCE(f.dd_status, '') NOT IN ('DD', 'CXL') AND COALESCE(f.membership_status, '') NOT LIKE 'Lapsed%'
        GROUP BY f.id, f.name, f.legacy_id, f.membership_status, f.dd_status ORDER BY last_dd DESC, f.name");
}

/** Groups of sales for the same child: two new-member sales in one term, or two trials within 45 days. */
function dc_sales(): array
{
    $rows = Db::all("SELECT s.id, s.sale_date, s.seller, s.outcome, s.family_id, s.child_id, s.child_name, s.class_label,
            f.name AS family, p.name AS class, TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS child
        FROM sales s LEFT JOIN families f ON f.id = s.family_id LEFT JOIN programmes p ON p.id = s.programme_id LEFT JOIN children c ON c.id = s.child_id
        WHERE s.outcome IN ('converted', 'trial') AND s.sale_date >= CURDATE() - INTERVAL 6 MONTH ORDER BY s.sale_date, s.id");
    $by = [];
    foreach ($rows as $r) {
        $first = strtolower((string) strtok(trim((string) $r['child_name']), ' '));
        $who = $r['child_id'] ? 'c' . $r['child_id'] : ($r['family_id'] && $first !== '' ? 'f' . $r['family_id'] . '|' . $first : null);
        if ($who === null) {
            continue;
        }
        $key = $r['outcome'] === 'converted' ? $who . '|m|' . term_range((string) $r['sale_date'])[2] : $who . '|t';
        $by[$key][] = $r;
    }
    $out = [];
    foreach ($by as $key => $list) {
        if (count($list) < 2) {
            continue;
        }
        if (str_ends_with($key, '|t')) {
            // Trials: only ones within 45 days of the one before count as the same trial logged twice
            $close = [];
            for ($i = 1; $i < count($list); $i++) {
                if ((strtotime($list[$i]['sale_date']) - strtotime($list[$i - 1]['sale_date'])) <= 45 * 86400) {
                    $close[$list[$i - 1]['id']] = $list[$i - 1];
                    $close[$list[$i]['id']] = $list[$i];
                }
            }
            $list = array_values($close);
            if (count($list) < 2) {
                continue;
            }
        }
        $r0 = $list[0];
        $out[] = ['kind' => $r0['outcome'] === 'converted' ? 'New member' : 'Trial', 'family_id' => $r0['family_id'], 'family' => $r0['family'],
            'child' => $r0['child'] !== '' ? $r0['child'] : (string) $r0['child_name'], 'sales' => $list];
    }
    usort($out, fn($a, $b) => strcmp((string) end($b['sales'])['sale_date'], (string) end($a['sales'])['sale_date']));
    return $out;
}

/** Ids of camp days paid from the camp balance whose pay_method is still 'cash' (the old way, before 21 Dec 2026). */
function dc_campacct_ids(): array
{
    $ids = [];
    foreach (Db::all("SELECT details FROM audit_log WHERE action = 'camp_payment' AND details LIKE '%\"method\":\"account\"%'") as $a) {
        $d = json_decode((string) $a['details'], true) ?: [];
        if (($d['method'] ?? '') === 'account') {
            foreach ((array) ($d['bookings'] ?? []) as $b) {
                $ids[(int) $b] = true;
            }
        }
    }
    if (!$ids) {
        return [];
    }
    return array_map('intval', array_column(Db::all('SELECT id FROM camp_bookings WHERE id IN (' . implode(',', array_keys($ids)) . ")
        AND pay_method = 'cash' AND paid > 0"), 'id'));
}

function dc_camp_rows(string $where, array $params = []): array
{
    return Db::all("SELECT b.*, c.first_name, c.last_name, c.camp_member, f.name AS family,
            EXISTS (SELECT 1 FROM enrolments e JOIN programmes p ON p.id = e.programme_id
                    WHERE e.child_id = c.id AND e.status = 'active' AND p.status IN ('live','pending') AND p.type = 'class') AS in_class
        FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id LEFT JOIN families f ON f.id = b.family_id
        WHERE $where ORDER BY b.day DESC, c.last_name, c.first_name", $params);
}

function dc_campacct(): array
{
    $ids = dc_campacct_ids();
    return $ids ? dc_camp_rows('b.id IN (' . implode(',', $ids) . ')') : [];
}

/** Camp days (not cancelled) where more has been paid than the day costs, priced the way the register prices them. */
function dc_campover(): array
{
    $skip = array_flip(dc_campacct_ids()); // those are priced as cash only because of the old label; they're listed separately
    $out = [];
    foreach (dc_camp_rows("b.cancelled = 0 AND b.paid > 0 AND b.day >= CURDATE() - INTERVAL 120 DAY") as $r) {
        if (isset($skip[(int) $r['id']])) {
            continue;
        }
        $member = !empty($r['camp_member']) || !empty($r['in_class']);
        $paidCash = ($r['pay_method'] ?? '') === 'cash';
        $price = camp_booking_price($r, $member, $paidCash ? 'cash' : 'card', $r['child_id'] ? camp_full_week((int) $r['child_id'], $r['day']) : false);
        if ((float) $r['paid'] > $price + 0.004) {
            $out[] = $r + ['price' => $price, 'over' => round((float) $r['paid'] - $price, 2), 'member' => $member];
        }
    }
    return $out;
}

/** The weekday of a class, from day_of_week or its name. */
function dc_class_day(array $p): string
{
    $d = ucfirst(strtolower(trim((string) ($p['day_of_week'] ?? ''))));
    if (in_array($d, CLASS_DAYS, true)) {
        return $d;
    }
    foreach (CLASS_DAYS as $day) {
        if (stripos((string) $p['name'], $day) !== false) {
            return $day;
        }
    }
    return '';
}

/** Children with two real classes on the same day at the same time whose dates overlap. */
function dc_twoclass(): array
{
    $rows = Db::all("SELECT e.id AS eid, e.child_id, e.trial, c.first_name, c.last_name, c.family_id, f.name AS family,
            p.id AS pid, p.name, p.day_of_week, p.starts_on, p.ends_on
        FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id LEFT JOIN families f ON f.id = c.family_id
        WHERE e.status = 'active' AND " . dc_real_class_sql() . " AND (p.ends_on IS NULL OR p.ends_on >= CURDATE())
        ORDER BY e.child_id, p.starts_on");
    $by = [];
    foreach ($rows as $r) {
        $by[(int) $r['child_id']][] = $r;
    }
    $out = [];
    foreach ($by as $list) {
        $n = count($list);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                [$a, $b] = [$list[$i], $list[$j]];
                $da = dc_class_day($a);
                $sa = class_slot($a);
                $sb = class_slot($b);
                if ($da === '' || $da !== dc_class_day($b) || !$sa || !$sb || $sa['time'] !== $sb['time']) {
                    continue;
                }
                $overlap = ($a['starts_on'] === null || $b['ends_on'] === null || $a['starts_on'] <= $b['ends_on'])
                    && ($b['starts_on'] === null || $a['ends_on'] === null || $b['starts_on'] <= $a['ends_on']);
                if ($overlap) {
                    $out[] = ['child_id' => (int) $a['child_id'], 'child' => trim($a['first_name'] . ' ' . $a['last_name']), 'family_id' => $a['family_id'],
                        'family' => $a['family'], 'day' => $da, 'time' => time_label($sa['time']), 'classes' => [$a, $b]];
                }
            }
        }
    }
    return $out;
}

/** True when a phone number has at least 10 digits / an email has an @ and a dot after it. */
function dc_has_phone(array $f): bool
{
    foreach (['phone', 'phone2'] as $k) {
        if (strlen((string) preg_replace('/\D+/', '', (string) ($f[$k] ?? ''))) >= 10) {
            return true;
        }
    }
    return false;
}

function dc_has_email(array $f): bool
{
    foreach (['email', 'email2'] as $k) {
        if (preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', trim((string) ($f[$k] ?? '')))) {
            return true;
        }
    }
    return false;
}

/** Current members (a child in a real class now) with no usable phone number or no usable email address. */
function dc_contact(): array
{
    $out = [];
    foreach (Db::all("SELECT f.id, f.name, f.legacy_id, f.phone, f.phone2, f.email, f.email2, f.membership_status FROM families f
        WHERE f.kind = 'parent' AND EXISTS (SELECT 1 FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
            WHERE c.family_id = f.id AND e.status = 'active' AND " . dc_real_class_sql() . ")
        ORDER BY f.name") as $f) {
        $missing = array_merge(dc_has_phone($f) ? [] : ['phone'], dc_has_email($f) ? [] : ['email']);
        if ($missing) {
            $out[] = $f + ['missing' => $missing];
        }
    }
    return $out;
}

/**
 * Invoices made in Ops (not 6B imports) in the last 18 months, not void, where the paid amount isn't the sum of the
 * payments recorded on it, or the status (paid / part paid / not paid) doesn't follow from the amounts.
 */
function dc_invoices(): array
{
    return Db::all("SELECT i.id, i.family_id, f.name AS family, i.total, i.paid_amount, i.status, i.issued_on, COALESCE(i.description, p.name) AS what,
            COALESCE(pay.s, 0) AS payments,
            CASE WHEN i.paid_amount <= 0 THEN IF(i.total <= 0, 'paid', 'not_paid') WHEN i.paid_amount + 0.005 >= i.total THEN 'paid' ELSE 'part_paid' END AS expected
        FROM invoices i LEFT JOIN families f ON f.id = i.family_id LEFT JOIN programmes p ON p.id = i.programme_id
        LEFT JOIN (SELECT invoice_id, SUM(amount) AS s FROM invoice_payments GROUP BY invoice_id) pay ON pay.invoice_id = i.id
        WHERE i.legacy_id IS NULL AND i.status <> 'void' AND COALESCE(i.issued_on, DATE(i.created_at)) >= CURDATE() - INTERVAL 18 MONTH
        HAVING ABS(i.paid_amount - payments) > 0.009 OR i.status <> expected
        ORDER BY i.issued_on DESC, i.id DESC LIMIT 500");
}

/** Every section's rows. */
function dc_all(): array
{
    $all = [];
    foreach (array_keys(DC_SECTIONS) as $k) {
        try {
            $all[$k] = ['rows' => ('dc_' . $k)(), 'error' => null];
        } catch (Throwable $e) {
            error_log('data check ' . $k . ': ' . $e->getMessage());
            $all[$k] = ['rows' => [], 'error' => 'This check couldn\'t run: ' . $e->getMessage()];
        }
    }
    return $all;
}

/** How many things each check found (for other pages and emails). */
function dc_counts(): array
{
    return array_map(fn($s) => $s['error'] ? null : count($s['rows']), dc_all());
}

/** GET /reports/data-check */
function report_data_check(): void
{
    Auth::require();
    render('reports/data_check', ['checks' => dc_all(), 'canFix' => function_exists('camp_money_allowed') ? camp_money_allowed() : Auth::isAdmin(),
        'title' => 'Data check']);
}

/** POST /reports/data-check/camp-account — record the listed days as paid from the account balance. */
function report_data_check_camp_account(): void
{
    Auth::require();
    if (!(function_exists('camp_money_allowed') ? camp_money_allowed() : Auth::isAdmin())) {
        flash('Only finance logins and admins can change how camp days were paid.', 'bad');
        redirect('/reports/data-check#campacct');
    }
    $ids = dc_campacct_ids();
    $n = $ids ? Db::run("UPDATE camp_bookings SET pay_method = 'account', updated_at = NOW() WHERE pay_method = 'cash' AND id IN (" . implode(',', $ids) . ')')->rowCount() : 0;
    if ($n) {
        audit('camp_account_relabel', null, null, ['bookings' => $ids]);
    }
    flash($n ? $n . ' camp day' . ($n === 1 ? '' : 's') . ' now recorded as paid from the account balance, so they\'re no longer counted as cash.' : 'Nothing to change.');
    redirect('/reports/data-check#campacct');
}

/* ---------- Families search by DD / payment reference ---------- */

/** The query with spaces taken out, upper case: how payment references are compared. */
function payref_norm(string $q): string
{
    return strtoupper((string) preg_replace('/\s+/', '', $q));
}

/**
 * Extra search condition for the families list: a payment reference (DD ref, RC, one-off …) or the reference on a
 * recorded payment (Smart Debit, Stripe, Breathe) containing what was typed. Only for searches with a digit in them,
 * at least 4 characters long, so names and short words search as before. Returns [sql, params] or ['', []].
 */
function payref_search_clause(string $q): array
{
    $ref = payref_norm($q);
    if (strlen($ref) < 4 || !preg_match('/\d/', $ref)) {
        return ['', []];
    }
    tag_kinds_ready();
    $tag = "SELECT 1 FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.related_type = 'family' AND tg.related_id = f.id AND t.kind <> 'tag'";
    $sql = ["EXISTS ($tag AND REPLACE(UPPER(t.name), ' ', '') LIKE ?)"];
    $params = ['%' . $ref . '%'];
    if (preg_match('/^\d{3,6}$/', $ref)) {
        // Just the number: any CS-style DD reference with exactly that number (CS7320, BCS7320, CCS7320 …)
        $sql[] = "EXISTS ($tag AND t.kind = 'dd' AND REPLACE(UPPER(t.name), ' ', '') REGEXP ?)";
        $params[] = '^[A-H]?CSC?0*' . $ref . '$';
    }
    if (strlen($ref) >= 5) {
        $sql[] = 'EXISTS (SELECT 1 FROM invoices i JOIN invoice_payments ip ON ip.invoice_id = i.id WHERE i.family_id = f.id AND UPPER(ip.ext_ref) LIKE ?)';
        $params[] = '%' . $ref . '%';
    }
    return ['(' . implode(' OR ', $sql) . ')', $params];
}

/** For the families list: which payment references matched the search, per family id. */
function payref_hits(array $familyIds, string $q): array
{
    $ref = payref_norm($q);
    $familyIds = array_values(array_filter(array_map('intval', $familyIds)));
    if (!$familyIds || payref_search_clause($q)[0] === '') {
        return [];
    }
    $in = implode(',', $familyIds);
    $hits = [];
    foreach (Db::all("SELECT tg.related_id AS fid, t.name, t.kind FROM taggings tg JOIN tags t ON t.id = tg.tag_id
        WHERE tg.related_type = 'family' AND tg.related_id IN ($in) AND t.kind <> 'tag'
          AND (REPLACE(UPPER(t.name), ' ', '') LIKE ? OR (t.kind = 'dd' AND REPLACE(UPPER(t.name), ' ', '') REGEXP ?))",
        ['%' . $ref . '%', preg_match('/^\d{3,6}$/', $ref) ? '^[A-H]?CSC?0*' . $ref . '$' : '^$']) as $t) {
        $hits[(int) $t['fid']][] = (TAG_KIND_SHORT[$t['kind']] ?? 'Ref') . ' ' . $t['name'];
    }
    if (strlen($ref) >= 5) {
        foreach (Db::all("SELECT i.family_id AS fid, ip.ext_ref, MAX(ip.paid_on) AS on_ FROM invoice_payments ip JOIN invoices i ON i.id = ip.invoice_id
            WHERE i.family_id IN ($in) AND UPPER(ip.ext_ref) LIKE ? GROUP BY i.family_id, ip.ext_ref ORDER BY on_ DESC", ['%' . $ref . '%']) as $p) {
            if (count($hits[(int) $p['fid']] ?? []) < 3) {
                $hits[(int) $p['fid']][] = 'Payment ' . $p['ext_ref'] . ' (' . fdate($p['on_']) . ')';
            }
        }
    }
    return $hits;
}
