<?php
declare(strict_types=1);

/*
 * Direct Debit upload file (24 Oct 2026). Invoices → "DD upload file" (Ben only). Builds the Smart Debit upload
 * (DirectDebitRef,Amount,DueDate,Comment, UTF-8 with BOM, CRLF, as the provider expects) from next term's
 * unpaid invoices for children in next term's classes:
 *   - Full term payers: the full amount still owed on each invoice
 *   - 3-way split (Option 3): £65 per invoice (or what's owed, if less)
 *   - everyone else: £95 per invoice for the first half term (or what's owed, if less)
 * Left out: recurring card (RC) payers, childcare voucher (CCV) payers, families with no DD reference, nothing owed. Nothing is recorded in Ops:
 * it only makes the file (payments are recorded later from the Smart Debit report).
 */

/** Only Ben and Ollie Clarke (users id 3, added 10 Nov 2026) can make the file. */
function dd_export_allowed(): bool
{
    // 13 Nov 2026 (Matt): Shelley Pollard can open the DD upload file too
    if ((int) (Auth::user()['id'] ?? 0) === 7) {
        return true;
    }
    $u = Auth::user() ?? [];
    return stripos(trim((string) ($u['name'] ?? '')), 'ben thornton') === 0 || (int) ($u['id'] ?? 0) === 3;
}

function dd_export_guard(): void
{
    Auth::require();
    if (!dd_export_allowed()) {
        http_response_code(403);
        exit('Only Ben and Ollie Clarke can make the Direct Debit upload file.');
    }
}

/** Next term's start: the earliest upcoming (pending) class term. */
function dd_export_term_start(): ?string
{
    $d = Db::value("SELECT MIN(starts_on) FROM programmes WHERE status = 'pending' AND archived = 0 AND type = 'class' AND starts_on >= CURDATE()");
    return $d ? (string) $d : null;
}

/** Work out the file. */
function dd_export_build(string $termStart, float $half, float $split, bool $test = false): array
{
    // Next term's classes = pending classes starting within 31 days of the earliest one.
    // Dummy run: this term's live classes instead (to check the file before next term's classes exist).
    $progs = $test
        ? Db::all("SELECT id, name, starts_on, ends_on FROM programmes WHERE status = 'live' AND archived = 0 AND type = 'class'")
        : Db::all(
            "SELECT id, name, starts_on, ends_on FROM programmes
             WHERE status = 'pending' AND archived = 0 AND type = 'class' AND starts_on BETWEEN ? - INTERVAL 31 DAY AND ? + INTERVAL 31 DAY",
            [$termStart, $termStart]
        );
    // Next term's classes only: by the term in the class name, or by start date counting the week before (31 Aug = Sep–Dec)
    if (!$test && function_exists('class_term_range')) {
        $want = class_term_range($termStart)[0];
        $progs = array_values(array_filter($progs, fn ($p) => class_term_range((string) $p['starts_on'], (string) $p['name'])[0] === $want));
    }
    $pids = array_map('intval', array_column($progs, 'id'));
    $out = ['progs' => $progs, 'lines' => [], 'rows' => [], 'checks' => [], 'excluded' => [], 'no_invoice' => [], 'total' => 0.0,
        'by_type' => ['full' => [0, 0.0], 'half' => [0, 0.0], 'split' => [0, 0.0], 'annual' => [0, 0.0]]];
    if (!$pids) {
        return $out;
    }
    $in = implode(',', $pids);

    // Tags that matter: DD refs, RC, full term, Option 3
    $tags = [];
    foreach (Db::all(
        "SELECT tg.related_id AS fid, t.name, t.kind FROM taggings tg JOIN tags t ON t.id = tg.tag_id
         WHERE tg.related_type = 'family' AND t.kind IN ('dd','rc','full','split')"
    ) as $t) {
        $tags[(int) $t['fid']][$t['kind']][] = trim((string) $t['name']);
        // 10 Nov 2026: Option 3 / full term payers often have their DD reference saved as that payment type
        // (e.g. BCS13512 as "3-way split"), so any name that looks like a DD reference counts as one too.
        if ($t['kind'] !== 'dd' && (preg_match('/^[A-H]?CS\s?C?\d{4,6}$/i', trim((string) $t['name'])) || preg_match('/^CAT\d{2,4}-[A-Z0-9]{6,16}$/i', trim((string) $t['name'])))) {
            $tags[(int) $t['fid']]['dd'][] = trim((string) $t['name']);
        }
    }

    // Unpaid invoices for next term's classes, where the child is (still) in that class
    $invs = Db::all(
        "SELECT i.id, i.family_id, i.total, i.paid_amount, i.status, p.name AS programme,
                f.name AS family, f.legacy_id, f.dd_status, f.membership_status, f.pays_card, f.hot_lead
         FROM invoices i JOIN programmes p ON p.id = i.programme_id JOIN families f ON f.id = i.family_id
         WHERE i.programme_id IN ($in) AND i.status IN ('not_paid','part_paid') AND i.total - i.paid_amount > 0.004
           AND EXISTS (SELECT 1 FROM enrolments e JOIN children c ON c.id = e.child_id
                       WHERE e.programme_id = i.programme_id AND e.status = 'active' AND e.trial = 0 AND c.family_id = i.family_id)
         ORDER BY f.legacy_id, i.id"
    );
    // 10 Nov 2026: childcare voucher (CCV) payers are never in the DD file: any payment method or reference with "CCV" in it
    $ccv = array_flip(array_map('intval', array_column(Db::all(
        "SELECT DISTINCT tg.related_id FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.related_type = 'family' AND t.name LIKE '%CCV%'"
    ), 'related_id')));
    // 10 Nov 2026 (Matt): cash payers pay in person, so never in the DD file; ANNUAL plans always go on "Check these"
    $cash = [];
    $annual = [];
    foreach (Db::all("SELECT tg.related_id AS fid, t.name FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.related_type = 'family' AND t.kind <> 'tag' AND (t.name LIKE '%CASH%' OR t.name LIKE '%ANNUAL%')") as $r) {
        if (preg_match('/\bCASH\b/i', $r['name'])) {
            $cash[(int) $r['fid']] = true;
        }
        if (preg_match('/\bANNUAL\b/i', $r['name'])) {
            $annual[(int) $r['fid']] = true;
        }
    }
    // Anything marked DO NOT BILL is never in the DD file
    $noBill = array_flip(array_map('intval', array_column(Db::all(
        "SELECT DISTINCT tg.related_id FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.related_type = 'family' AND t.name LIKE '%DO NOT BILL%'"
    ), 'related_id')));
    $failed = array_flip(array_map('intval', array_column(Db::all('SELECT DISTINCT family_id FROM dd_failures WHERE resolved_at IS NULL'), 'family_id')));

    // HSM / HFSM classes are never billed by Direct Debit (10 Nov 2026): leave their invoices out
    $byFam = [];
    $hsmOnly = [];
    $hsmOwed = [];
    foreach ($invs as $i) {
        if (preg_match('/\bH(F)?SM\b/i', (string) $i['programme'])) {
            $hsmOnly[(int) $i['family_id']] = $i;
            $hsmOwed[(int) $i['family_id']] = ($hsmOwed[(int) $i['family_id']] ?? 0) + (float) $i['total'] - (float) $i['paid_amount'];
            continue;
        }
        $byFam[(int) $i['family_id']][] = $i;
    }
    foreach ($hsmOnly as $hf => $i) {
        if (!isset($byFam[$hf])) {
            $out['excluded'][] = ['family_id' => $hf, 'family' => $i['family'], 'cs' => $i['legacy_id'] ? 'CS' . (int) $i['legacy_id'] : '',
                'owed' => round($hsmOwed[$hf] ?? 0, 2), 'invoices' => 0, 'why' => 'HSM / HFSM class: not billed by Direct Debit', 'cat' => 'hsm'];
        } else {
            // 10 Nov 2026: in the file for their other classes, but the HSM / HFSM invoice isn't collected by DD
            $out['excluded'][] = ['family_id' => $hf, 'family' => $i['family'], 'cs' => $i['legacy_id'] ? 'CS' . (int) $i['legacy_id'] : '',
                'owed' => round($hsmOwed[$hf] ?? 0, 2), 'invoices' => 0, 'why' => 'HSM / HFSM class (rest of their bill is handled as normal)', 'cat' => 'hsm', 'partial' => true];
        }
    }
    foreach ($byFam as $fid => $list) {
        $f = $list[0];
        $tg = $tags[$fid] ?? [];
        $cs = $f['legacy_id'] ? 'CS' . (int) $f['legacy_id'] : '';
        $owedAll = array_sum(array_map(fn($i) => (float) $i['total'] - (float) $i['paid_amount'], $list));
        $base = ['family_id' => $fid, 'family' => $f['family'], 'cs' => $cs, 'owed' => $owedAll, 'invoices' => count($list)];
        // Asked not to be collected in this run: left out, but they keep their Live DD status (ddskip.php)
        if (function_exists('dd_skip_reason') && ($skip = dd_skip_reason((int) $fid, $termStart)) !== null) {
            $out['excluded'][] = $base + ['why' => 'Left out at their request' . ($skip !== '' ? ': ' . $skip : ''), 'skipped' => true, 'cat' => 'skip'];
            continue;
        }
        // Recurring card payers are never in the DD file
        if (!empty($tg['rc']) || !empty($f['pays_card']) || stripos((string) $f['membership_status'], 'recurring card') !== false) {
            $out['excluded'][] = $base + ['why' => 'Recurring card payer (RC)', 'cat' => 'rc'];
            continue;
        }
        if (isset($noBill[$fid])) {
            $out['excluded'][] = $base + ['why' => 'Marked DO NOT BILL', 'cat' => 'nobill'];
            continue;
        }
        if (isset($cash[$fid])) {
            $out['excluded'][] = $base + ['why' => 'Cash payer (pays in person)', 'cat' => 'cash'];
            continue;
        }
        // Childcare voucher payers (CCV) are never in the DD file
        if (isset($ccv[$fid])) {
            $out['excluded'][] = $base + ['why' => 'Pays by childcare vouchers (CCV)', 'cat' => 'ccv'];
            continue;
        }
        // Which DD reference
        // 10 Nov 2026: old 6B references often have extra words ("CS21147 TT", "CASH CS18641"): use just the CS/BCS part
        $refs = array_values(array_unique(array_filter(array_map(
            fn($r) => preg_match('/\b([A-H]?CS)\s?(C?)(\d{4,6})\b/i', $r, $mm) ? strtoupper($mm[1] . $mm[2] . $mm[3]) : strtoupper(preg_replace('/\s+/', '', $r)),
            $tg['dd'] ?? []
        ))));
        $note = '';
        if (!$refs) {
            if (strcasecmp((string) $f['dd_status'], 'DD') === 0 && $cs !== '') {
                $refs = [$cs];
                $note = 'No DD reference saved: used their CS number';
            } else {
                // 20 Nov 2026 (Matt): hot leads have been put in a class hoping they'll sign up but aren't processed members yet,
                // so their money isn't counted as "expected": own group, left out of the no-DD totals and the dashboard banner
                $out['excluded'][] = $base + (!empty($f['hot_lead'])
                    ? ['why' => 'Hot lead: not fully signed up as a member yet (not counted)', 'cat' => 'hot']
                    : ['why' => 'No Direct Debit reference' . ($f['dd_status'] ? ' (DD: ' . $f['dd_status'] . ')' : ''), 'cat' => 'noref']);
                continue;
            }
        }
        $ref = in_array($cs, $refs, true) ? $cs : $refs[0];
        if (count($refs) > 1) {
            $note = trim($note . ' More than one DD reference (' . implode(', ', $refs) . '): all put on ' . $ref . '.');
        }
        $type = !empty($tg['full']) ? 'full' : (!empty($tg['split']) ? 'split' : 'half');
        if (isset($annual[$fid])) {
            $type = 'annual'; // 10 Nov 2026: its own group on the preview (amount worked out as a half term; always checked by hand)
        }
        $amount = 0.0;
        foreach ($list as $i) {
            $owed = round((float) $i['total'] - (float) $i['paid_amount'], 2);
            $amount += match ($type) { 'full' => $owed, 'split' => min($split, $owed), default => min($half, $owed) };
        }
        $amount = round($amount, 2);
        if ($amount <= 0) {
            continue;
        }
        if (isset($failed[$fid])) {
            $note = trim($note . ' Has an unresolved failed DD.');
        }
        if (isset($annual[$fid])) {
            $note = trim($note . ' ANNUAL plan: check by hand before uploading.');
        }
        $out['rows'][] = $base + ['ref' => $ref, 'type' => $type, 'amount' => $amount, 'note' => $note,
            'progs' => implode(', ', array_unique(array_map(fn($i) => strtok((string) $i['programme'], ' '), $list)))];
        $out['lines'][$ref] = round(($out['lines'][$ref] ?? 0) + $amount, 2);
        $out['by_type'][$type][0]++;
        $out['by_type'][$type][1] += $amount;
        $out['total'] += $amount;
        if ($note !== '') {
            $out['checks'][] = end($out['rows']);
        }
    }
    // Children in next term's classes with no unpaid or paid invoice at all (may need invoicing first)
    $out['no_invoice'] = Db::all(
        "SELECT DISTINCT f.id AS family_id, f.name AS family, f.legacy_id
         FROM enrolments e JOIN children c ON c.id = e.child_id JOIN families f ON f.id = c.family_id
         WHERE e.programme_id IN ($in) AND e.status = 'active' AND e.trial = 0
           AND NOT EXISTS (SELECT 1 FROM invoices i WHERE i.family_id = f.id AND i.programme_id = e.programme_id AND i.status <> 'void')
         ORDER BY f.name LIMIT 500"
    );
    // 13 Nov 2026: open tasks on each left-out family (e.g. "NO DD ON SIGN UP"), so it's clear at a glance why
    $exIds = array_values(array_unique(array_map(fn ($x) => (int) $x['family_id'], $out['excluded'])));
    if ($exIds) {
        $open = [];
        foreach (Db::all("SELECT id, related_id, title, due_on FROM tasks WHERE related_type = 'family' AND done_at IS NULL AND related_id IN (" . implode(',', $exIds) . ") ORDER BY due_on IS NULL, due_on, id") as $t) {
            $open[(int) $t['related_id']][] = $t;
        }
        foreach ($out['excluded'] as &$x) {
            $x['tasks'] = $open[(int) $x['family_id']] ?? [];
        }
        unset($x);
    }
    usort($out['rows'], fn($a, $b) => strnatcmp($a['ref'], $b['ref']));
    return $out;
}

/** GET /invoices/dd-export — preview, or ?download=1 for the CSV. */
function dd_export(): void
{
    dd_export_guard();
    @set_time_limit(120);
    $termStart = (string) input('term', dd_export_term_start() ?? '');
    $due = (string) input('due', '');
    $half = (float) (input('half', '95') ?: 95);
    $split = (float) (input('split', '65') ?: 65);
    if (!valid_date($termStart)) {
        $termStart = (string) (dd_export_term_start() ?? date('Y-m-d'));
    }
    if (!valid_date($due)) {
        $due = $termStart;
    }
    $test = input('test') === '1';
    $d = dd_export_build($termStart, $half, $split, $test);
    if (input('download') === '1') {
        $csv = "\xEF\xBB\xBFDirectDebitRef,Amount,DueDate,Comment\r\n";
        foreach ($d['lines'] as $ref => $amt) {
            $csv .= $ref . ',' . number_format($amt, 2, '.', '') . ',' . $due . ",\r\n";
        }
        audit('dd_export', null, null, ['term' => $termStart, 'due' => $due, 'lines' => count($d['lines']), 'total' => round($d['total'], 2)]);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . ($test ? 'DUMMY-' : '') . 'dd-upload_' . date('Y-m-d', strtotime($due)) . '_' . date('Hi') . '.csv"');
        header('Cache-Control: no-store');
        echo $csv;
        exit;
    }
    render('invoices/dd_export', $d + compact('termStart', 'due', 'half', 'split', 'test') + ['title' => 'Direct Debit upload file']);
}

/**
 * Money that can't be collected by Direct Debit because the family has no DD reference saved (13 Nov 2026).
 * Shown at the top of everyone's dashboard. Worked out from the DD upload file's figures, cached for 20 minutes.
 */
function dd_nodd_summary(bool $fresh = false): array
{
    $file = APP_ROOT . '/storage/nodd_summary.json';
    if (!$fresh && is_file($file) && filemtime($file) > time() - 1200) {
        $c = json_decode((string) file_get_contents($file), true);
        if (is_array($c)) {
            return $c;
        }
    }
    $out = ['total' => 0.0, 'families' => 0, 'no_task' => 0, 'term' => '', 'at' => date('Y-m-d H:i:s')];
    try {
        $term = (string) (dd_export_term_start() ?? '');
        if ($term !== '' && valid_date($term)) {
            $d = dd_export_build($term, 95, 65);
            $noref = array_values(array_filter($d['excluded'], fn ($x) => ($x['cat'] ?? '') === 'noref'));
            $out['total'] = round(array_sum(array_column($noref, 'owed')), 2);
            $out['families'] = count($noref);
            $out['no_task'] = count(array_filter($noref, fn ($x) => empty($x['tasks'])));
            $out['term'] = $term;
        }
    } catch (Throwable) {
        return $out;
    }
    @file_put_contents($file, json_encode($out));
    return $out;
}
