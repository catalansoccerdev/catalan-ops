<?php
declare(strict_types=1);

/* Camp text audience (25 Oct 2026): families who had a camp day or a class place in the last 12 months and aren't booked on the October camp. Admin. */

const CAMPAUD_FROM = '2026-10-26';
const CAMPAUD_TO = '2026-10-30';

/** [family ids to text, info] */
function campaud_ids(): array
{
    $since = date('Y-m-d', strtotime('-12 months'));
    $today = date('Y-m-d');
    $camp = array_map('intval', array_column(Db::all(
        "SELECT DISTINCT COALESCE(b.family_id, c.family_id) AS f FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
         WHERE b.day BETWEEN ? AND ? AND COALESCE(b.cancelled, 0) = 0", [$since, $today]), 'f'));
    $class = array_map('intval', array_column(Db::all(
        "SELECT DISTINCT COALESCE(e.family_id, c.family_id) AS f FROM enrolments e JOIN programmes p ON p.id = e.programme_id
         LEFT JOIN children c ON c.id = e.child_id
         WHERE p.status IN ('live', 'complete') AND p.starts_on <= ? AND (p.ends_on IS NULL OR p.ends_on >= ?)
           AND (e.trial = 0 OR e.trial IS NULL OR e.trial_on >= ?)", [$today, $since, $since]), 'f'));
    $booked = array_map('intval', array_column(Db::all(
        "SELECT DISTINCT COALESCE(b.family_id, c.family_id) AS f FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
         WHERE b.day BETWEEN ? AND ? AND COALESCE(b.cancelled, 0) = 0", [CAMPAUD_FROM, CAMPAUD_TO]), 'f'));
    // Bookings still only in the old Camp CRM
    $crmBooked = [];
    try {
        $db = camp_db();
        $a = strtotime(CAMPAUD_FROM . ' 00:00:00');
        $b = strtotime(CAMPAUD_TO . ' 23:59:59');
        $rows = $db->query("SELECT DISTINCT b.player, p.guardian FROM camps_bookings b JOIN players p ON p.idx = b.player WHERE b.bdate BETWEEN $a AND $b AND b.flag <> 1")->fetchAll();
        $pmap = array_column(Db::all('SELECT legacy_id, child_id FROM camp_player_map'), 'child_id', 'legacy_id');
        $cmap = array_column(Db::all('SELECT legacy_id, family_id FROM camp_customer_map'), 'family_id', 'legacy_id');
        foreach ($rows as $r) {
            $fid = isset($cmap[(int) $r['guardian']]) ? (int) $cmap[(int) $r['guardian']] : 0;
            if (!$fid && isset($pmap[(int) $r['player']])) {
                $fid = (int) Db::value('SELECT family_id FROM children WHERE id = ?', [(int) $pmap[(int) $r['player']]]);
            }
            if ($fid) {
                $crmBooked[] = $fid;
            }
        }
    } catch (Throwable $ex) {
        $crmBooked = [];
    }
    $out = array_flip(array_merge($booked, $crmBooked));
    $ids = array_values(array_diff(array_unique(array_filter(array_merge($camp, $class))), array_keys($out)));
    sort($ids);
    return [$ids, ['camp_12m' => count(array_unique($camp)), 'class_12m' => count(array_unique($class)), 'booked_oct_ops' => count(array_unique($booked)),
        'booked_oct_crm_only' => count(array_diff(array_unique($crmBooked), $booked))]];
}

function admin_camp_audience(): void
{
    try {
        campaud_get();
    } catch (Throwable $ex) {
        api_json(['error' => $ex->getMessage() . ' @' . $ex->getLine()]);
    }
}

function campaud_get(): void
{
    Auth::requireAdmin();
    @set_time_limit(120);
    [$ids, $info] = campaud_ids();
    if (input('fam')) { // Ops family + whether they're already in the Camp CRM
        $fid = (int) input('fam');
        $f = Db::one('SELECT id, legacy_id, name, email, email2, phone, phone2, address1, address2, city, postcode, medical_consent_at, camp_terms_at, childcare_vouchers, voucher_payer FROM families WHERE id = ?', [$fid]);
        $kids = Db::all('SELECT * FROM children WHERE family_id = ?', [$fid]);
        $db = camp_db();
        $hits = [];
        $digits = fn($p) => substr(preg_replace('/\D/', '', (string) $p), -10);
        foreach ($db->query('SELECT idx, name, email, email2, telephone, mobile, mobile2, postcode FROM customers')->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $why = [];
            foreach ([$f['email'], $f['email2']] as $e) {
                if ($e && in_array(strtolower(trim($e)), [strtolower(trim((string) $c['email'])), strtolower(trim((string) $c['email2']))], true)) { $why[] = 'email'; }
            }
            foreach ([$f['phone'], $f['phone2']] as $p) {
                $p = $digits($p);
                if (strlen($p) >= 10 && in_array($p, [$digits($c['telephone']), $digits($c['mobile']), $digits($c['mobile2'])], true)) { $why[] = 'phone'; }
            }
            if (strcasecmp(trim((string) $c['name']), trim((string) $f['name'])) === 0) { $why[] = 'name'; }
            if ($why) { $hits[] = $c + ['why' => implode(',', array_unique($why))]; }
        }
        foreach ($kids as $k) {
            $st = $db->prepare('SELECT p.idx, p.firstname, p.lastname, p.dob, p.guardian, c.name FROM players p LEFT JOIN customers c ON c.idx = p.guardian WHERE p.firstname LIKE ? AND p.lastname LIKE ?');
            $st->execute([trim($k['first_name']), trim($k['last_name'])]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) { $hits[] = ['player' => $p, 'why' => 'child name']; }
        }
        $map = Db::all('SELECT legacy_id FROM camp_customer_map WHERE family_id = ?', [$fid]);
        $sample = $db->query('SELECT * FROM customers ORDER BY idx DESC LIMIT 2')->fetchAll(PDO::FETCH_ASSOC);
        $psample = $db->query('SELECT * FROM players ORDER BY idx DESC LIMIT 2')->fetchAll(PDO::FETCH_ASSOC);
        api_json(['family' => $f, 'children' => $kids, 'crm_matches' => $hits, 'camp_map' => $map, 'sample_customers' => $sample, 'sample_players' => $psample]);
    }
    if (input('recon')) { // Camp CRM money for one day (read-only)
        $db = camp_db();
        $d = (string) input('recon');
        $a = strtotime("$d 00:00:00 Europe/London");
        $out = ['ledger_cols' => array_column($db->query('SHOW COLUMNS FROM ledger')->fetchAll(), 'Field'),
                'booking_cols' => array_column($db->query('SHOW COLUMNS FROM camps_bookings')->fetchAll(), 'Field')];
        $st = $db->prepare('SELECT * FROM ledger WHERE date BETWEEN ? AND ? ORDER BY idx');
        $st->execute([$a, $a + 86399]);
        $out['ledger'] = $st->fetchAll(PDO::FETCH_ASSOC);
        $st = $db->prepare('SELECT paymethod, paidwhen, COUNT(*) n, SUM(paid) paid FROM camps_bookings WHERE bdate BETWEEN ? AND ? AND flag <> 1 GROUP BY paymethod, paidwhen');
        $st->execute([$a, $a + 86399]);
        $out['day_bookings'] = $st->fetchAll(PDO::FETCH_ASSOC);
        api_json($out);
    }
    if (input('crm')) { // read-only look in the Camp CRM for these children
        $db = camp_db();
        $out = [];
        foreach (explode(',', (string) input('crm')) as $nm) {
            [$fn, $ln] = array_pad(explode(' ', trim($nm), 2), 2, '');
            if (str_starts_with($nm, 'parent:')) {
                $st = $db->prepare('SELECT p.idx, p.firstname, p.lastname, p.dob, p.guardian, c.name AS parent FROM players p JOIN customers c ON c.idx = p.guardian WHERE c.name LIKE ? OR c.email LIKE ?');
                $st->execute(['%' . substr($nm, 7) . '%', '%' . substr($nm, 7) . '%']);
            } else {
            $st = $db->prepare('SELECT p.idx, p.firstname, p.lastname, p.dob, p.guardian, c.name AS parent FROM players p LEFT JOIN customers c ON c.idx = p.guardian WHERE p.firstname LIKE ? AND p.lastname LIKE ?');
            $st->execute([$fn . '%', $ln . '%']);
            }
            foreach ($st->fetchAll() as $p) {
                $b = $db->prepare('SELECT idx, bdate, flag, paid, paymethod, addon_am, addon_pm FROM camps_bookings WHERE player = ? AND bdate >= ? ORDER BY bdate');
                $b->execute([(int) $p['idx'], strtotime('2026-10-01')]);
                $p['bookings'] = array_map(fn($r) => date('D d M', (int) $r['bdate']) . ' flag' . $r['flag'] . ' paid' . $r['paid'] . ' ' . $r['paymethod'] . ' am' . $r['addon_am'] . ' pm' . $r['addon_pm'], $b->fetchAll());
                $out[$nm][] = $p;
            }
            $out[$nm] ??= 'no player found';
        }
        if (input('cols')) {
            foreach (['camps_bookings', 'players', 'customers', 'ledger'] as $t) {
                $out['cols'][$t] = array_column($db->query("SHOW COLUMNS FROM $t")->fetchAll(), 'Field');
            }
            $out['sample'] = $db->query('SELECT * FROM camps_bookings ORDER BY idx DESC LIMIT 3')->fetchAll(PDO::FETCH_ASSOC);
        }
        api_json($out);
    }
    if (input('sent')) { // replies sent from inbox@ since the camp text
        $since = strtotime((string) input('since', '2026-10-25 12:30:00'));
        $out = [];
        foreach (glob(DDMAIL_DIR . '/.Sent*', GLOB_ONLYDIR) ?: [] as $d) {
            foreach (array_merge(glob("$d/cur/*") ?: [], glob("$d/new/*") ?: []) as $f) {
                if (filemtime($f) < $since - 3600) { continue; }
                $raw = (string) @file_get_contents($f, false, null, 0, 200000);
                $e = custmail_parse($raw);
                if (!$e['received'] || strtotime($e['received']) < $since) { continue; }
                $to = preg_match('/^To:\s*(.*)$/mi', str_replace("\r\n", "\n", explode("\n\n", str_replace("\r\n", "\n", $raw), 2)[0]), $m) ? trim($m[1]) : '';
                $out[] = $e['received'] . ' | to ' . $to . ' | ' . $e['subject'] . ' | ' . mb_substr(preg_replace('/\s+/', ' ', $e['text']), 0, 160);
            }
        }
        sort($out);
        api_json(['dirs' => array_map('basename', glob(DDMAIL_DIR . '/.Sent*', GLOB_ONLYDIR) ?: []), 'sent' => $out]);
    }
    if (input('mail')) { // emails since the camp text went out (12:30 25 Oct)
        $since = strtotime((string) input('since', '2026-10-25 12:30:00'));
        $out = [];
        foreach (custmail_files(max(2, (int) ceil((time() - $since) / 86400) + 1)) as [$file, $folder]) {
            $e = custmail_parse((string) @file_get_contents($file, false, null, 0, 400000));
            if (!$e['received'] || strtotime($e['received']) < $since || preg_match('/edirectdebit|amazon|morrisons|tradeprint/i', $e['from_addr'])) {
                continue;
            }
            [$fid, $how] = custmail_match($e);
            $out[] = ['at' => $e['received'], 'folder' => $folder, 'from' => $e['from_name'] . ' <' . $e['from_addr'] . '>', 'subject' => $e['subject'],
                'family' => $fid ? $fid . ' ' . Db::value('SELECT name FROM families WHERE id = ?', [$fid]) . ' (' . $how . ')' : null, 'text' => custmail_mask(mb_substr($e['text'], 0, 1500))];
        }
        usort($out, fn($x, $y) => strcmp($x['at'], $y['at']));
        api_json($out);
    }
    if (input('ids')) { // to text: has a mobile, not in a payment dispute, not already sent the camp text today
        $in = $ids ? implode(',', $ids) : '0';
        $done = array_flip(array_map('intval', array_column(Db::all("SELECT DISTINCT related_id FROM notes WHERE related_type = 'family' AND created_at >= CURDATE()
            AND body LIKE 'Text sent (%October half-term camp starts tomorrow%'"), 'related_id')));
        $out = [];
        foreach (Db::all("SELECT id, phone, phone2 FROM families WHERE id IN ($in) AND COALESCE(membership_status, '') NOT LIKE 'Lapsed Dispute%'") as $f) {
            if (!isset($done[(int) $f['id']]) && (sms_mobile($f['phone']) ?: sms_mobile($f['phone2'])) !== '') {
                $out[] = (int) $f['id'];
            }
        }
        api_json(['ids' => $out, 'already_sent' => count($done)]);
    }
    if (input('compose')) {
        sms_compose($ids, '/families', (string) input('body', ''), 0);
    }
    $in = $ids ? implode(',', $ids) : '0';
    $mob = 0;
    $byStatus = [];
    $byConsent = [];
    foreach (Db::all("SELECT id, phone, phone2, membership_status, privacy_consent, kind FROM families WHERE id IN ($in)") as $f) {
        $has = (sms_mobile($f['phone']) ?: sms_mobile($f['phone2'])) !== '';
        $mob += $has ? 1 : 0;
        $k = (string) ($f['membership_status'] ?: '(none)');
        $byStatus[$k] = ($byStatus[$k] ?? 0) + ($has ? 1 : 0);
        $c = (string) ($f['privacy_consent'] ?? 'null') . '/' . (string) $f['kind'];
        $byConsent[$c] = ($byConsent[$c] ?? 0) + ($has ? 1 : 0);
    }
    arsort($byStatus);
    api_json($info + ['families' => count($ids), 'with_mobile' => $mob, 'by_status_with_mobile' => $byStatus, 'consent_kind' => $byConsent]);
}

/** POST /admin/camp-audience — add camp days to the old Camp CRM (same as its own website bookings: unpaid, cash, standard hours). */
function admin_camp_audience_add(): void
{
    Auth::requireAdmin();
    $db = camp_db();
    $out = [];
    foreach ((array) input('add', []) as $line) { // "player|YYYY-MM-DD"
        [$player, $day] = array_pad(explode('|', (string) $line), 2, '');
        $player = (int) $player;
        if (!$player || !preg_match('/^2026-10-(2[6-9]|30)$/', $day)) {
            $out[] = "$line: skipped (bad input)";
            continue;
        }
        $a = strtotime("$day 00:00:00 UTC");
        $st = $db->prepare('SELECT idx, flag FROM camps_bookings WHERE player = ? AND bdate BETWEEN ? AND ?');
        $st->execute([$player, $a, $a + 86399]);
        if ($ex = $st->fetch()) {
            $out[] = "$line: already booked (#" . $ex['idx'] . ', flag ' . $ex['flag'] . ')';
            continue;
        }
        $ins = $db->prepare("INSERT INTO camps_bookings (bdate, player, flag, addon_am, addon_pm, paid, paymethod, paidwhen, arrived, freegift, hadlunch) VALUES (?, ?, 0, 0, 0, 0, 'cash', 'today', 0, 0, 0)");
        $ins->execute([strtotime("$day 08:30:00 UTC"), $player]);
        $out[] = "$line: added #" . $db->lastInsertId();
    }
    foreach ((array) input('move', []) as $line) { // "player|from|to": move a booked day, keeping its add-ons and payment
        [$player, $from, $to] = array_pad(explode('|', (string) $line), 3, '');
        $player = (int) $player;
        if (!$player || !preg_match('/^2026-10-(2[6-9]|30)$/', $from) || !preg_match('/^2026-10-(2[6-9]|30)$/', $to)) {
            $out[] = "$line: skipped (bad input)";
            continue;
        }
        $day = function (string $d) use ($db, $player) {
            $a = strtotime("$d 00:00:00 UTC");
            $st = $db->prepare('SELECT idx FROM camps_bookings WHERE player = ? AND flag <> 1 AND bdate BETWEEN ? AND ?');
            $st->execute([$player, $a, $a + 86399]);
            return $st->fetchColumn();
        };
        $src = $day($from);
        if (!$src) { $out[] = "$line: no booking on $from"; continue; }
        if ($day($to)) { $out[] = "$line: already booked on $to"; continue; }
        $db->prepare('UPDATE camps_bookings SET bdate = ? WHERE idx = ?')->execute([strtotime("$to 08:30:00 UTC"), (int) $src]);
        $out[] = "$line: moved #$src";
    }
    foreach ((array) input('hours', []) as $line) { // "player|day|am|pm": set early drop-off / late pick-up on a booked day
        [$player, $d, $am, $pm] = array_pad(explode('|', (string) $line), 4, '');
        $a = strtotime("$d 00:00:00 UTC");
        $st = $db->prepare('UPDATE camps_bookings SET addon_am = ?, addon_pm = ? WHERE player = ? AND flag <> 1 AND bdate BETWEEN ? AND ?');
        $st->execute([(int) $am ? 1 : 0, (int) $pm ? 1 : 0, (int) $player, $a, $a + 86399]);
        $out[] = "$line: " . $st->rowCount() . ' changed';
    }
    foreach ((array) input('cancel', []) as $line) { // "player|day": mark that day cancelled (flag 1), as the CRM does
        [$player, $d] = array_pad(explode('|', (string) $line), 2, '');
        $a = strtotime("$d 00:00:00 UTC");
        $st = $db->prepare('DELETE FROM camps_bookings WHERE player = ? AND paid = 0 AND bdate BETWEEN ? AND ?'); // the CRM cancels by deleting the booking
        $st->execute([(int) $player, $a, $a + 86399]);
        $out[] = "$line: " . $st->rowCount() . ' cancelled';
    }
    if ($fid = (int) input('newcust', 0)) { // create a Camp CRM account from an Ops family (and the children ticked)
        $f = Db::one('SELECT * FROM families WHERE id = ?', [$fid]);
        $stamp = date('d/m/Y H:i:s');
        $db->prepare("INSERT INTO customers (name, credit, email, email2, address, postcode, telephone, mobile, mobile2, medical_consent, tos, notes, voucher_payer, ccv_customer, tags, contact_pref_email, riskoption)
                      VALUES (?, 0, ?, ?, ?, ?, '', ?, ?, ?, ?, ?, ?, 0, '', 1, 0)")
            ->execute([trim((string) $f['name']), (string) $f['email'], (string) ($f['email2'] ?? ''), trim(implode(', ', array_filter([$f['address1'], $f['address2'], $f['city']]))),
                (string) ($f['postcode'] ?? ''), (string) $f['phone'], (string) ($f['phone2'] ?? ''),
                $f['medical_consent_at'] ? strtotime((string) $f['medical_consent_at']) : 0, $f['camp_terms_at'] ? strtotime((string) $f['camp_terms_at']) : 0,
                "[$stamp] TEAM [Ops] Customer record created from Ops (CS" . $f['legacy_id'] . ")\n", (int) ($f['voucher_payer'] ?? 0)]);
        $cid = (int) $db->lastInsertId();
        try { Db::run("INSERT IGNORE INTO camp_customer_map (legacy_id, family_id, matched_by) VALUES (?, ?, 'ops')", [$cid, $fid]); } catch (Throwable $ex) { $out[] = 'map: ' . $ex->getMessage(); }
        $out[] = "customer $cid created";
        foreach ((array) input('kids', []) as $kid) {
            $k = Db::one('SELECT * FROM children WHERE id = ? AND family_id = ?', [(int) $kid, $fid]);
            if (!$k) { continue; }
            $db->prepare("INSERT INTO players (guardian, firstname, lastname, dob, birthday, skill_flag, member_flag, renew_flag, prizes, lastprize, rafflewin, notes, tags) VALUES (?, ?, ?, ?, 0, 0, ?, 0, 0, 0, 0, ?, '')")
                ->execute([$cid, trim((string) $k['first_name']), trim((string) $k['last_name']), $k['date_of_birth'] ? strtotime($k['date_of_birth'] . ' 08:30:00 UTC') : 0,
                    (int) input('member', 0), '[' . date('d/m/Y') . "] Record created from Ops\n"]);
            $pid = (int) $db->lastInsertId();
            try { Db::run('INSERT IGNORE INTO camp_player_map (legacy_id, child_id) VALUES (?, ?)', [$pid, (int) $k['id']]); } catch (Throwable $ex) { $out[] = 'pmap: ' . $ex->getMessage(); }
            $out[] = "player $pid " . $k['first_name'];
        }
    }
    audit('camp_crm_bookings_added', null, null, ['lines' => $out]);
    api_json($out);
}
