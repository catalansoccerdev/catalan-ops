<?php
declare(strict_types=1);

/*
 * Link to the old Camp CRM (_team) database, used to copy camp data into Ops.
 * The connection details are read from _team's own config file so no password is stored in Ops.
 */

const CAMP_CRM_CONFIG = '/home/catalans/public_html/_team/load-database.php';

function camp_db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $src = is_file(CAMP_CRM_CONFIG) ? (string) file_get_contents(CAMP_CRM_CONFIG) : '';
    if (!preg_match('/if\s*\(\s*!\s*\$local_dev\s*\)\s*\{\s*\$db\s*=\s*new\s+mysqli\(\s*"([^"]*)"\s*,\s*"([^"]*)"\s*,\s*"([^"]*)"\s*,\s*"([^"]*)"/', $src, $m)) {
        throw new RuntimeException('Could not read the Camp CRM database settings.');
    }
    $pdo = new PDO('mysql:host=' . $m[1] . ';dbname=' . $m[4] . ';charset=utf8mb4', $m[2], $m[3], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    return $pdo;
}

/* ---------- Copying the Camp CRM into Ops ---------- */

const CAMP_SYNC_STEPS = [
    'setup' => 'Camps, weeks, closed days, prices and day settings',
    'customers' => 'Parents (matched to Ops families by email or mobile)',
    'players' => 'Children (matched by first name within the family)',
    'bookings' => 'Camp day bookings',
    'ledger' => 'Payments / receipts history',
    'extras' => 'Cancellation logs and vouchers',
];

function camp_ts_date(int|string|null $ts): ?string
{
    $ts = (int) $ts;
    return $ts > 0 ? date('Y-m-d', $ts) : null;
}

function camp_ts_datetime(int|string|null $ts): ?string
{
    $ts = (int) $ts;
    return $ts > 0 ? date('Y-m-d H:i:s', $ts) : null;
}

function camp_phone10(?string $p): string
{
    $d = preg_replace('/\D+/', '', (string) $p);
    return strlen($d) >= 10 ? substr($d, -10) : '';
}

/** GET /admin/camp-import */
function admin_camp_import(): void
{
    Auth::requireAdmin();
    $counts = [];
    try {
        $db = camp_db();
        foreach (['camps', 'customers', 'players', 'camps_bookings', 'ledger'] as $t) {
            $counts['old_' . $t] = (int) $db->query("SELECT COUNT(*) FROM $t")->fetchColumn();
        }
        $error = null;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
    foreach (['camps', 'camp_customer_map', 'camp_player_map', 'camp_bookings', 'camp_ledger'] as $t) {
        $counts['ops_' . $t] = (int) Db::value("SELECT COUNT(*) FROM $t");
    }
    $last = Db::one("SELECT created_at, details FROM audit_log WHERE action = 'camp_sync' ORDER BY id DESC LIMIT 1");
    render('admin/camp_import', compact('counts', 'error', 'last') + ['title' => 'Copy camps from the Camp CRM', 'steps' => CAMP_SYNC_STEPS]);
}

/** POST /admin/camp-import/run — one batch of one step. Returns JSON {done, next, note}. */
function admin_camp_import_run(): void
{
    Auth::requireAdmin();
    @set_time_limit(120);
    $step = (string) input('step', '');
    $offset = max(0, (int) input('offset', 0));
    header('Content-Type: application/json');
    try {
        $res = match ($step) {
            'setup' => camp_sync_setup(),
            'customers' => camp_sync_customers($offset, 1500),
            'players' => camp_sync_players($offset, 2000),
            'bookings' => camp_sync_bookings($offset, 5000),
            'ledger' => camp_sync_ledger($offset, 8000),
            'extras' => camp_sync_extras(),
            default => throw new RuntimeException('Unknown step'),
        };
        if ($res['done'] && $step === 'extras') {
            audit('camp_sync', null, null, ['finished' => date('Y-m-d H:i')]);
        }
        echo json_encode(['ok' => true] + $res);
    } catch (Throwable $e) {
        error_log((string) $e);
        echo json_encode(['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 300)]);
    }
    exit;
}

function camp_sync_setup(): array
{
    $db = camp_db();
    $n = 0;
    foreach ($db->query('SELECT * FROM camps')->fetchAll() as $c) {
        $id = Db::value('SELECT id FROM camps WHERE legacy_id = ?', [$c['idx']]);
        if ($id) {
            Db::run('UPDATE camps SET title = ?, live = ? WHERE id = ?', [trim((string) $c['title']), (int) $c['live'] ? 1 : 0, $id]);
        } else {
            $id = Db::insert('camps', ['legacy_id' => $c['idx'], 'title' => trim((string) $c['title']) ?: 'Camp', 'live' => (int) $c['live'] ? 1 : 0]);
        }
        foreach (['week1', 'week2', 'week3'] as $w) {
            if ((int) $c[$w] > 0) {
                $d = new DateTime('@' . (int) $c[$w]);
                $d->setTimezone(new DateTimeZone(date_default_timezone_get()));
                $d->modify('monday this week');
                Db::run('INSERT IGNORE INTO camp_weeks (camp_id, week_start) VALUES (?, ?)', [$id, $d->format('Y-m-d')]);
            }
        }
        $n++;
    }
    Db::run('DELETE FROM camp_closed_dates');
    foreach ($db->query('SELECT closeddate FROM camps_closed_dates')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        if ($d = camp_ts_date($t)) {
            Db::run('INSERT IGNORE INTO camp_closed_dates (day) VALUES (?)', [$d]);
        }
    }
    $i = 0;
    foreach ($db->query('SELECT * FROM positems ORDER BY idx')->fetchAll() as $p) {
        Db::run(
            'INSERT INTO camp_pos_items (code, title, cost, class, sort) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE title = VALUES(title), cost = VALUES(cost), class = VALUES(class), sort = VALUES(sort)',
            [mb_substr((string) $p['ids'], 0, 20) ?: 'item' . $p['idx'], (string) $p['title'], (float) $p['cost'], (int) $p['class'], $i++]
        );
    }
    foreach ($db->query('SELECT * FROM date_properties')->fetchAll() as $p) {
        if (!$d = camp_ts_date($p['date'])) {
            continue;
        }
        Db::run(
            'INSERT INTO camp_day_settings (legacy_id, day, type, name, text_value, num_value, long_value) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE day = VALUES(day), type = VALUES(type), name = VALUES(name), text_value = VALUES(text_value),
               num_value = VALUES(num_value), long_value = VALUES(long_value)',
            [$p['idx'], $d, (int) $p['type'], (string) $p['pid'], $p['sval'], $p['dval'], $p['lval']]
        );
    }
    return ['done' => true, 'next' => 0, 'note' => "$n camps"];
}

function camp_sync_customers(int $offset, int $limit): array
{
    $db = camp_db();
    $rows = $db->query("SELECT * FROM customers ORDER BY idx LIMIT $limit OFFSET $offset")->fetchAll();
    if (!$rows) {
        // Credit on each family = the sum of its camp accounts.
        Db::run('UPDATE families f JOIN (SELECT family_id, SUM(credit) c FROM camp_customer_map GROUP BY family_id) m ON m.family_id = f.id SET f.camp_credit = m.c');
        return ['done' => true, 'next' => 0, 'note' => 'credit totals updated'];
    }
    static $maps = null;
    if ($maps === null) {
        $maps = ['legacy' => [], 'email' => [], 'phone' => []];
        foreach (Db::all('SELECT legacy_id, family_id FROM camp_customer_map') as $m) {
            $maps['legacy'][(int) $m['legacy_id']] = (int) $m['family_id'];
        }
        foreach (Db::all("SELECT id, email, email2, phone, phone2 FROM families WHERE kind = 'parent' ORDER BY id") as $f) {
            foreach (['email', 'email2'] as $k) {
                $e = strtolower(trim((string) $f[$k]));
                if ($e !== '' && !isset($maps['email'][$e])) {
                    $maps['email'][$e] = (int) $f['id'];
                }
            }
            foreach (['phone', 'phone2'] as $k) {
                $p = camp_phone10($f[$k]);
                if ($p !== '' && !isset($maps['phone'][$p])) {
                    $maps['phone'][$p] = (int) $f['id'];
                }
            }
        }
    }
    $made = $matched = $skippedSpam = 0;
    foreach ($rows as $c) {
        $legacy = (int) $c['idx'];
        $email = strtolower(trim((string) $c['email']));
        $email2 = strtolower(trim((string) $c['email2']));
        $phones = array_values(array_filter(array_map('camp_phone10', [$c['mobile'], $c['mobile2'], $c['telephone']])));
        $fid = $maps['legacy'][$legacy] ?? null;
        $by = 'map';
        if (!$fid) {
            foreach ([$email, $email2] as $e) {
                if ($e !== '' && isset($maps['email'][$e])) {
                    $fid = $maps['email'][$e];
                    $by = 'email';
                    break;
                }
            }
        }
        if (!$fid) {
            foreach ($phones as $p) {
                if (isset($maps['phone'][$p])) {
                    $fid = $maps['phone'][$p];
                    $by = 'mobile';
                    break;
                }
            }
        }
        if (!$fid && !campspam_should_import($db, $c)) {
            $skippedSpam++; // no camp history and no UK phone, or deleted before as spam (campspam.php)
            continue;
        }
        if (!$fid) {
            $name = trim((string) $c['name']) ?: ($email ?: 'Camp customer #' . $legacy);
            $fid = (int) Db::insert('families', [
                'kind' => 'parent',
                'name' => mb_substr($name, 0, 190),
                'email' => $email !== '' ? mb_substr($email, 0, 190) : null,
                'email2' => $email2 !== '' && $email2 !== $email ? mb_substr($email2, 0, 190) : null,
                'phone' => trim((string) $c['mobile']) !== '' ? mb_substr(trim((string) $c['mobile']), 0, 40) : (trim((string) $c['telephone']) ?: null),
                'phone2' => trim((string) $c['mobile2']) !== '' ? mb_substr(trim((string) $c['mobile2']), 0, 40) : null,
                'postcode' => trim((string) $c['postcode']) !== '' ? mb_substr(strtoupper(trim((string) $c['postcode'])), 0, 20) : null,
                'membership_status' => 'Camp Customer',
            ]);
            $by = 'new';
            $made++;
            if ($email !== '') {
                $maps['email'][$email] = $fid;
            }
            foreach ($phones as $p) {
                $maps['phone'][$p] ??= $fid;
            }
        } elseif ($by !== 'map') {
            $matched++;
        }
        $maps['legacy'][$legacy] = $fid;
        Db::run(
            'INSERT INTO camp_customer_map (legacy_id, family_id, credit, matched_by) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE family_id = VALUES(family_id), credit = VALUES(credit)',
            [$legacy, $fid, round((float) $c['credit'], 2), $by]
        );
        $notes = trim((string) $c['notes']);
        if (mb_strlen($notes) > 60000) {
            $notes = '…' . mb_substr($notes, -60000); // the Camp CRM appends to its notes; keep the newest part
        }
        Db::run(
            'UPDATE families SET medical_consent_at = COALESCE(?, medical_consent_at), camp_terms_at = COALESCE(?, camp_terms_at),
               camp_risk = ?, voucher_payer = GREATEST(voucher_payer, ?), childcare_vouchers = GREATEST(childcare_vouchers, ?),
               camp_notes = IF(? = \'\', camp_notes, IF(camp_notes IS NULL OR camp_notes = \'\' OR LOCATE(camp_notes, ?) > 0, ?, IF(LOCATE(?, camp_notes) > 0, camp_notes, RIGHT(CONCAT(camp_notes, CHAR(10), ?), 120000)))),
               postcode = COALESCE(postcode, ?)
             WHERE id = ?',
            [camp_ts_datetime($c['medical_consent']), camp_ts_datetime($c['tos']), (int) $c['riskoption'], (int) $c['voucher_payer'] ? 1 : 0,
                (int) $c['ccv_customer'] ? 1 : 0, $notes, $notes, $notes, $notes, $notes,
                trim((string) $c['postcode']) !== '' ? mb_substr(strtoupper(trim((string) $c['postcode'])), 0, 20) : null, $fid]
        );
    }
    return ['done' => false, 'next' => $offset + count($rows), 'note' => "new families $made, matched $matched, spam skipped $skippedSpam"];
}

function camp_sync_players(int $offset, int $limit): array
{
    $db = camp_db();
    $rows = $db->query("SELECT * FROM players ORDER BY idx LIMIT $limit OFFSET $offset")->fetchAll();
    if (!$rows) {
        return ['done' => true, 'next' => 0, 'note' => ''];
    }
    $fam = [];
    foreach (Db::all('SELECT legacy_id, family_id FROM camp_customer_map') as $m) {
        $fam[(int) $m['legacy_id']] = (int) $m['family_id'];
    }
    $known = [];
    foreach (Db::all('SELECT legacy_id, child_id FROM camp_player_map') as $m) {
        $known[(int) $m['legacy_id']] = (int) $m['child_id'];
    }
    $made = $skipped = 0;
    $kidsCache = [];
    foreach ($rows as $p) {
        $legacy = (int) $p['idx'];
        $fid = $fam[(int) $p['guardian']] ?? null;
        $first = trim((string) $p['firstname']);
        $dob = camp_ts_date($p['dob']) ?: camp_ts_date($p['birthday']);
        if ($dob && ($dob < '1995-01-01' || $dob > date('Y-m-d'))) {
            $dob = null;
        }
        $cid = $known[$legacy] ?? null;
        $by = 'map';
        if (!$cid) {
            if (!$fid) {
                $skipped++;
                continue;
            }
            if (!isset($kidsCache[$fid])) {
                $kidsCache[$fid] = Db::all('SELECT id, first_name, date_of_birth FROM children WHERE family_id = ?', [$fid]);
            }
            foreach ($kidsCache[$fid] as $k) {
                if ($first !== '' && mb_strtolower(trim((string) $k['first_name'])) === mb_strtolower($first)) {
                    $cid = (int) $k['id'];
                    $by = 'name';
                    break;
                }
            }
            if (!$cid && $dob) {
                foreach ($kidsCache[$fid] as $k) {
                    if ($k['date_of_birth'] === $dob) {
                        $cid = (int) $k['id'];
                        $by = 'dob';
                        break;
                    }
                }
            }
            if (!$cid) {
                $cid = (int) Db::insert('children', [
                    'family_id' => $fid,
                    'first_name' => mb_substr($first ?: '(no name)', 0, 120),
                    'last_name' => trim((string) $p['lastname']) !== '' ? mb_substr(trim((string) $p['lastname']), 0, 120) : null,
                    'date_of_birth' => $dob,
                ]);
                $kidsCache[$fid][] = ['id' => $cid, 'first_name' => $first, 'date_of_birth' => $dob];
                $by = 'new';
                $made++;
            }
            Db::run('INSERT INTO camp_player_map (legacy_id, child_id, matched_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE child_id = VALUES(child_id)', [$legacy, $cid, $by]);
        }
        Db::run(
            'UPDATE children SET camp_member = ?, camp_skill = ?, camp_prizes = ?, camp_last_prize = ?, camp_raffle_win = ?,
               camp_notes = NULLIF(?, \'\'), date_of_birth = COALESCE(date_of_birth, ?) WHERE id = ?',
            [(int) $p['member_flag'] ? 1 : 0, (int) $p['skill_flag'], (int) $p['prizes'], camp_ts_date($p['lastprize']), camp_ts_date($p['rafflewin']),
                mb_substr(trim((string) $p['notes']), -60000), $dob, $cid]
        );
    }
    return ['done' => false, 'next' => $offset + count($rows), 'note' => "new children $made, no parent $skipped"];
}

function camp_sync_bookings(int $offset, int $limit): array
{
    $db = camp_db();
    $rows = $db->query("SELECT * FROM camps_bookings ORDER BY idx LIMIT $limit OFFSET $offset")->fetchAll();
    if (!$rows) {
        return ['done' => true, 'next' => 0, 'note' => ''];
    }
    $kid = [];
    foreach (Db::all('SELECT m.legacy_id, m.child_id, c.family_id FROM camp_player_map m JOIN children c ON c.id = m.child_id') as $m) {
        $kid[(int) $m['legacy_id']] = [(int) $m['child_id'], $m['family_id'] ? (int) $m['family_id'] : null];
    }
    $stmt = Db::pdo()->prepare(
        'INSERT INTO camp_bookings (legacy_id, day, child_id, family_id, addon_am, addon_pm, cancelled, paid, pay_method, paid_when, arrived_at, absent, free_gift, had_lunch)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE day = VALUES(day), child_id = VALUES(child_id), family_id = VALUES(family_id), addon_am = VALUES(addon_am),
           addon_pm = VALUES(addon_pm), cancelled = VALUES(cancelled), paid = VALUES(paid), pay_method = VALUES(pay_method), paid_when = VALUES(paid_when),
           arrived_at = VALUES(arrived_at), absent = VALUES(absent), free_gift = VALUES(free_gift), had_lunch = VALUES(had_lunch)'
    );
    $orphans = 0;
    Db::pdo()->beginTransaction();
    foreach ($rows as $b) {
        $day = camp_ts_date($b['bdate']);
        if (!$day) {
            continue;
        }
        [$cid, $fid] = $kid[(int) $b['player']] ?? [null, null];
        if (!$cid) {
            $orphans++;
        }
        $arr = (int) $b['arrived'];
        $stmt->execute([
            (int) $b['idx'], $day, $cid, $fid, (int) $b['addon_am'] ? 1 : 0, (int) $b['addon_pm'] ? 1 : 0, (int) $b['flag'] === 1 ? 1 : 0,
            round((float) $b['paid'], 2), $b['paymethod'] ?: null, $b['paidwhen'] ?: null, $arr > 0 ? camp_ts_datetime($arr) : null, $arr < 0 ? 1 : 0,
            (int) $b['freegift'] !== 0 ? 1 : 0, (int) $b['hadlunch'] ? 1 : 0,
        ]);
    }
    Db::pdo()->commit();
    return ['done' => false, 'next' => $offset + count($rows), 'note' => $orphans ? "$orphans with no child" : ''];
}

function camp_sync_ledger(int $offset, int $limit): array
{
    $db = camp_db();
    $rows = $db->query("SELECT * FROM ledger ORDER BY idx LIMIT $limit OFFSET $offset")->fetchAll();
    if (!$rows) {
        return ['done' => true, 'next' => 0, 'note' => ''];
    }
    $fam = array_column(Db::all('SELECT legacy_id, family_id FROM camp_customer_map'), 'family_id', 'legacy_id');
    $kid = array_column(Db::all('SELECT legacy_id, child_id FROM camp_player_map'), 'child_id', 'legacy_id');
    $stmt = Db::pdo()->prepare('INSERT IGNORE INTO camp_ledger (legacy_id, family_id, child_id, at, items, value, method) VALUES (?, ?, ?, ?, ?, ?, ?)');
    Db::pdo()->beginTransaction();
    foreach ($rows as $l) {
        $items = (string) $l['items'];
        $method = str_contains($items, 'added to account') ? 'account' : (str_contains($items, 'Received:') ? 'cash' : null);
        $stmt->execute([(int) $l['idx'], $fam[$l['customer']] ?? null, $kid[$l['player']] ?? null, camp_ts_datetime($l['date']) ?? '2000-01-01 00:00:00',
            mb_substr($items, 0, 5000), round((float) $l['value'], 2), $method]);
    }
    Db::pdo()->commit();
    return ['done' => false, 'next' => $offset + count($rows), 'note' => ''];
}

function camp_sync_extras(): array
{
    $db = camp_db();
    $fam = array_column(Db::all('SELECT legacy_id, family_id FROM camp_customer_map'), 'family_id', 'legacy_id');
    foreach ($db->query('SELECT * FROM cancel_logs')->fetchAll() as $c) {
        Db::run(
            'INSERT INTO camp_cancel_logs (legacy_id, family_id, logged_at, booking_day, charge, note) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE family_id = VALUES(family_id), charge = VALUES(charge), note = VALUES(note)',
            [$c['idx'], $fam[$c['custidx']] ?? null, camp_ts_datetime($c['logdate']), camp_ts_date($c['bookingdate']), (float) $c['charge_val'], $c['note']]
        );
    }
    foreach ($db->query('SELECT * FROM customer_vouchers')->fetchAll() as $v) {
        Db::run(
            'INSERT INTO camp_vouchers (legacy_id, family_id, issued_on, credit_total, days_purchased, rate_per_day, notes) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE family_id = VALUES(family_id), issued_on = VALUES(issued_on), credit_total = VALUES(credit_total),
               days_purchased = VALUES(days_purchased), rate_per_day = VALUES(rate_per_day), notes = VALUES(notes)',
            [$v['idx'], $fam[$v['customer']] ?? null, camp_ts_date($v['issued_date']), (float) $v['credit_total'], (int) $v['days_purchased'], (float) $v['rate_per_day'], $v['notes']]
        );
    }
    return ['done' => true, 'next' => 0, 'note' => 'done'];
}
