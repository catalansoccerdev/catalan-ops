<?php
declare(strict_types=1);

/*
 * Staff holidays and sickness (replaces the "TERM HOLIDAY ALLOCATION AND SICKNESS" tab in Operations Master).
 * The weekly rota uses these to warn when someone on it is booked off.
 */

const LEAVE_KINDS = ['holiday' => 'Holiday', 'sickness' => 'Sickness', 'other' => 'Other time off'];

/** Leave overlapping a date range: [staff_id => [rows]]. */
function leave_between(string $from, string $to): array
{
    $out = [];
    foreach (Db::all('SELECT * FROM staff_leave WHERE starts_on <= ? AND ends_on >= ? ORDER BY starts_on', [$to, $from]) as $r) {
        $out[(int) $r['staff_id']][] = $r;
    }
    return $out;
}

/** The leave row covering this person on this date, if any. */
function leave_covering(array $leave, int $staffId, string $date): ?array
{
    foreach ($leave[$staffId] ?? [] as $r) {
        if ($r['starts_on'] <= $date && $r['ends_on'] >= $date) {
            return $r;
        }
    }
    return null;
}

function leave_label(array $r): string
{
    $d = $r['starts_on'] === $r['ends_on'] ? fdate($r['starts_on'], 'D j M') : fdate($r['starts_on'], 'j M') . ' – ' . fdate($r['ends_on'], 'j M');
    return LEAVE_KINDS[$r['kind']] . ' · ' . $d;
}

/** Days off between two dates (inclusive). */
function leave_days(string $from, string $to): int
{
    return (int) (new DateTime($from))->diff(new DateTime($to))->days + 1;
}

/** GET /staff/leave — this term's holidays and sickness, plus anything booked further ahead. */
function staff_leave_index(): void
{
    Auth::require();
    [$from, $to, $termLabel] = term_range(date('Y-m-d'));
    $rows = Db::all(
        'SELECT l.*, s.name AS staff_name FROM staff_leave l JOIN staff s ON s.id = l.staff_id
         WHERE l.ends_on >= ? ORDER BY l.starts_on, s.name',
        [$from]
    );
    // Planned rota sessions that fall on someone's days off
    $clashes = Db::all(
        "SELECT r.id, r.shift_date, r.start_time, r.pitch, r.staff_id, s.name AS staff_name, p.name AS class_name, l.kind
         FROM rota_shifts r JOIN staff s ON s.id = r.staff_id
         JOIN staff_leave l ON l.staff_id = r.staff_id AND r.shift_date BETWEEN l.starts_on AND l.ends_on
         LEFT JOIN programmes p ON p.id = r.programme_id
         WHERE r.status = 'planned' AND r.shift_date >= CURDATE() ORDER BY r.shift_date, r.start_time LIMIT 100"
    );
    $totals = [];
    foreach ($rows as $r) {
        if ($r['starts_on'] > $to) {
            continue;
        }
        $t = &$totals[$r['staff_name']];
        $t = $t ?? ['holiday' => 0, 'sickness' => 0, 'other' => 0];
        $t[$r['kind']] += leave_days(max($r['starts_on'], $from), min($r['ends_on'], $to));
        unset($t);
    }
    ksort($totals);
    $staffList = Db::all('SELECT id, name FROM staff WHERE active = 1 ORDER BY name');
    render('staff/leave', compact('rows', 'clashes', 'totals', 'staffList', 'from', 'to', 'termLabel') + ['title' => 'Holidays & sickness']);
}

/** POST /staff/leave — book someone off. */
function staff_leave_add(): void
{
    Auth::requireAdmin();
    $back = (string) input('back', '');
    $back = preg_match('#^/staff(/\d+|/leave)?$#', $back) ? $back : '/staff/leave';
    $staff = Db::one('SELECT * FROM staff WHERE id = ?', [(int) input('staff_id', 0)]);
    $start = (string) input('starts_on', '');
    $end = (string) input('ends_on', '') ?: $start;
    $kind = (string) input('kind', 'holiday');
    if (!$staff || !valid_date($start) || !valid_date($end)) {
        flash('Pick who, and the first day off.', 'bad');
        redirect($back);
    }
    if ($end < $start) {
        [$start, $end] = [$end, $start];
    }
    if (!isset(LEAVE_KINDS[$kind])) {
        $kind = 'holiday';
    }
    $id = Db::insert('staff_leave', [
        'staff_id' => $staff['id'], 'starts_on' => $start, 'ends_on' => $end, 'kind' => $kind,
        'note' => mb_substr(trim((string) input('note', '')), 0, 255) ?: null, 'created_by' => Auth::id(),
    ]);
    $shifts = (int) Db::value("SELECT COUNT(*) FROM rota_shifts WHERE staff_id = ? AND status = 'planned' AND shift_date BETWEEN ? AND ?", [$staff['id'], $start, $end]);
    $marked = 0;
    if ($shifts && input('mark_absent') === '1') {
        $marked = Db::run("UPDATE rota_shifts SET status = 'absent' WHERE staff_id = ? AND status = 'planned' AND shift_date BETWEEN ? AND ?", [$staff['id'], $start, $end])->rowCount();
    }
    audit('leave_added', 'staff', (int) $staff['id'], ['leave_id' => $id, 'from' => $start, 'to' => $end, 'kind' => $kind, 'marked_absent' => $marked]);
    $msg = $staff['name'] . ' booked off: ' . strtolower(LEAVE_KINDS[$kind]) . ', ' . ($start === $end ? fdate($start, 'D j M') : fdate($start, 'j M') . ' – ' . fdate($end, 'j M')) . '.';
    if ($marked) {
        $msg .= " $marked rota " . ($marked === 1 ? 'session' : 'sessions') . ' marked absent — find cover on the rota.';
    } elseif ($shifts) {
        $msg .= " They're on the rota for $shifts " . ($shifts === 1 ? 'session' : 'sessions') . ' in that time — the rota now flags them.';
    }
    flash($msg, $shifts && !$marked ? 'bad' : 'ok');
    redirect($back);
}

/** POST /staff/leave/{id}/delete */
function staff_leave_delete(int $id): void
{
    Auth::requireAdmin();
    $r = Db::one('SELECT l.*, s.name FROM staff_leave l JOIN staff s ON s.id = l.staff_id WHERE l.id = ?', [$id]) ?? not_found();
    Db::run('DELETE FROM staff_leave WHERE id = ?', [$id]);
    audit('leave_removed', 'staff', (int) $r['staff_id'], ['from' => $r['starts_on'], 'to' => $r['ends_on'], 'kind' => $r['kind']]);
    flash('Removed ' . $r['name'] . "'s " . strtolower(LEAVE_KINDS[$r['kind']]) . '. Sessions already marked absent stay absent — change them on the rota if needed.');
    $back = (string) input('back', '');
    redirect(preg_match('#^/staff(/\d+|/leave)?$#', $back) ? $back : '/staff/leave');
}

/* ---------- One-off import from the Operations Master tab ---------- */

/** Match a name from the sheet to a staff member, using names and aliases, then first names. */
function leave_match_staff(string $name, array $staff): ?int
{
    $n = mb_strtolower(trim(preg_replace('/\s+/', ' ', $name)));
    if ($n === '') {
        return null;
    }
    $first = [];
    foreach ($staff as $s) {
        $names = array_merge([$s['name']], array_map('trim', explode(',', (string) $s['aliases'])));
        foreach ($names as $alias) {
            $a = mb_strtolower(trim($alias));
            if ($a !== '' && ($a === $n || str_replace(' ', '', $a) === str_replace(' ', '', $n))) {
                return (int) $s['id'];
            }
        }
        $first[mb_strtolower(strtok($s['name'], ' '))][] = (int) $s['id'];
    }
    $f = strtok($n, ' ');
    return isset($first[$f]) && count($first[$f]) === 1 ? $first[$f][0] : null;
}

const LEAVE_MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

/**
 * Turn a cell like "22nd - 30th HOLIDAY", "8th May", "4th and 5th June" or "28th ILLNESS"
 * into date ranges. Where no month is written, $defaultMonth is used and the row is marked as a guess.
 */
function leave_parse_cell(string $text, int $year, int $defaultMonth): array
{
    $t = trim($text);
    if ($t === '' || preg_match('/^(n\/?a|-+)$/i', $t)) {
        return [];
    }
    $kind = preg_match('/\b(ill|illness|sick|sickness|unwell|injur\w*|hospital|covid)\b/i', $t) ? 'sickness' : 'holiday';
    // A month written later in the cell applies to the days before it ("4th and 5th June").
    $cellMonth = null;
    if (preg_match_all('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]*\b/i', $t, $mm)) {
        $cellMonth = LEAVE_MONTHS[strtolower(substr(end($mm[1]), 0, 3))];
    }
    $out = [];
    foreach (preg_split('/[,;\/]+/', $t) as $part) {
        $pm = null;
        if (preg_match('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\b/i', $part, $m)) {
            $pm = LEAVE_MONTHS[strtolower(substr($m[1], 0, 3))];
        }
        $month = $pm ?? $cellMonth ?? $defaultMonth;
        $guessed = $pm === null && $cellMonth === null;
        if (!preg_match_all('/\b(\d{1,2})(?:st|nd|rd|th)?\b/i', $part, $dm)) {
            continue;
        }
        $days = array_map('intval', $dm[1]);
        $isRange = count($days) === 2 && preg_match('/\d\s*(?:st|nd|rd|th)?\s*(-|–|to|until|till)\s*\d/i', $part);
        $ranges = $isRange ? [[$days[0], $days[1]]] : array_map(fn($d) => [$d, $d], $days);
        foreach ($ranges as [$a, $b]) {
            $m2 = $month;
            if ($b < $a) { // e.g. "28th - 3rd" runs into next month
                $m2 = $month % 12 + 1;
            }
            if (!checkdate($month, $a, $year) || !checkdate($m2, $b, $year + ($m2 < $month ? 1 : 0))) {
                continue;
            }
            $out[] = [
                'starts_on' => sprintf('%04d-%02d-%02d', $year, $month, $a),
                'ends_on' => sprintf('%04d-%02d-%02d', $year + ($m2 < $month ? 1 : 0), $m2, $b),
                'kind' => $kind, 'guessed' => $guessed,
            ];
        }
    }
    // Join single days next to each other into one block ("4th and 5th June").
    usort($out, fn($x, $y) => strcmp($x['starts_on'], $y['starts_on']));
    $merged = [];
    foreach ($out as $r) {
        $last = end($merged);
        if ($last && $last['kind'] === $r['kind'] && date('Y-m-d', strtotime($last['ends_on'] . ' +1 day')) === $r['starts_on']) {
            $merged[count($merged) - 1]['ends_on'] = $r['ends_on'];
        } else {
            $merged[] = $r;
        }
    }
    return $merged;
}

/** Read the pasted/uploaded tab. Only the top "SICKNESS/ HOLIDAYS" block is used (it stops at "LEAVING CATALAN"). */
function leave_parse_sheet(string $raw, int $year, int $defaultMonth): array
{
    $staff = Db::all('SELECT id, name, aliases FROM staff');
    $rows = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $cells = str_contains($line, "\t") ? explode("\t", $line) : str_getcsv($line, ',', '"', '');
        $name = trim((string) ($cells[0] ?? ''));
        if (preg_match('/^(leaving|mon|tue|wed|thu|fri|sat|sun)\b/i', $name)) {
            break;
        }
        if ($name === '' || preg_match('/sickness|holidays?/i', $name)) {
            continue;
        }
        foreach (array_slice($cells, 1) as $cell) {
            $cell = trim((string) $cell);
            foreach (leave_parse_cell($cell, $year, $defaultMonth) as $r) {
                $rows[] = $r + ['sheet_name' => $name, 'text' => $cell, 'staff_id' => leave_match_staff($name, $staff)];
            }
        }
    }
    return $rows;
}

function staff_leave_import_page(): void
{
    Auth::requireAdmin();
    render('staff/leave_import', [
        'rows' => null, 'year' => (int) date('Y'), 'month' => (int) date('n'),
        'staffList' => Db::all('SELECT id, name FROM staff ORDER BY active DESC, name'), 'title' => 'Import holidays & sickness',
    ]);
}

/** POST /staff/leave/import — read the pasted tab and show what was found, for checking. */
function staff_leave_import_preview(): void
{
    Auth::requireAdmin();
    $raw = (string) ($_POST['sheet'] ?? '');
    if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
        $raw = (string) file_get_contents($_FILES['file']['tmp_name']);
    }
    $year = max(2020, min(2100, (int) input('year', date('Y'))));
    $month = max(1, min(12, (int) input('month', date('n'))));
    $rows = $raw !== '' ? leave_parse_sheet(mb_substr($raw, 0, 500000), $year, $month) : [];
    foreach ($rows as &$r) {
        $r['exists'] = $r['staff_id'] && Db::value(
            'SELECT id FROM staff_leave WHERE staff_id = ? AND starts_on = ? AND ends_on = ?', [$r['staff_id'], $r['starts_on'], $r['ends_on']]
        );
    }
    unset($r);
    if (!$rows) {
        flash($raw === '' ? 'Paste the tab (or choose the file) first.' : 'No dates found in that. Check you copied the SICKNESS/ HOLIDAYS rows.', 'bad');
        redirect('/staff/leave/import');
    }
    render('staff/leave_import', [
        'rows' => $rows, 'year' => $year, 'month' => $month,
        'staffList' => Db::all('SELECT id, name FROM staff ORDER BY active DESC, name'), 'title' => 'Import holidays & sickness',
    ]);
}

/** POST /staff/leave/import/confirm — save the ticked rows. */
function staff_leave_import_confirm(): void
{
    Auth::requireAdmin();
    $rows = $_POST['r'] ?? [];
    $added = 0;
    $skipped = 0;
    foreach (is_array($rows) ? $rows : [] as $r) {
        if (!is_array($r) || ($r['use'] ?? '') !== '1') {
            continue;
        }
        $sid = (int) ($r['staff_id'] ?? 0);
        $from = (string) ($r['starts_on'] ?? '');
        $to = (string) ($r['ends_on'] ?? '') ?: $from;
        $kind = isset(LEAVE_KINDS[$r['kind'] ?? '']) ? $r['kind'] : 'holiday';
        if (!$sid || !valid_date($from) || !valid_date($to) || !Db::value('SELECT id FROM staff WHERE id = ?', [$sid])) {
            $skipped++;
            continue;
        }
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        if (Db::value('SELECT id FROM staff_leave WHERE staff_id = ? AND starts_on = ? AND ends_on = ?', [$sid, $from, $to])) {
            $skipped++;
            continue;
        }
        Db::insert('staff_leave', [
            'staff_id' => $sid, 'starts_on' => $from, 'ends_on' => $to, 'kind' => $kind,
            'note' => mb_substr(trim((string) ($r['text'] ?? '')), 0, 255) ?: null, 'source' => 'sheet', 'created_by' => Auth::id(),
        ]);
        $added++;
    }
    audit('leave_imported', null, null, ['added' => $added, 'skipped' => $skipped]);
    flash("$added " . ($added === 1 ? 'entry' : 'entries') . ' imported' . ($skipped ? ", $skipped skipped (no person, bad date or already in Ops)" : '') . '.', $added ? 'ok' : 'bad');
    redirect('/staff/leave');
}
