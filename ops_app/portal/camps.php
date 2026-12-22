<?php
/**
 * Camp booking in the parent account (21 Dec 2026): the shared part.
 * Used by the parent account (main site, PHP 7.4) and by Ops' Stripe webhook (PHP 8.3, controllers/booking.php),
 * so it only uses the PDO it is given and plain PHP 7.4. Every function is pcamp_*.
 *
 * Matt's rules (21 Dec 2026):
 *  - paying online is at the card price, with a prompt that cash on the day is £2.50 a day cheaper;
 *  - no deposits: a day is paid in full now, or not at all;
 *  - booked straight away (there's no waiting for staff);
 *  - camp-only families (no class) can book too, at non-member prices.
 * Bookings go into Ops camp_bookings like a staff booking made in Ops (not into the old Camp CRM).
 * Prices follow Ops' camp_booking_price() and its settings (camp_day_card, camp_day_cash, camp_day_member,
 * camp_day_member_cash, camp_week, camp_addon_am, camp_addon_pm).
 * Brothers and sisters: 10% off (setting portal_camp_sibling_pct) when they're paid for in advance (card, vouchers,
 * Tax-Free Childcare), saved on each day as a "Sibling discount" price, as staff do by hand. Paying on the day, staff take it off then.
 * Switch: setting portal_camps = on | test (only families listed in portal_camps_families) | anything else = off.
 */

if (!function_exists('pcamp_rates')) {

    function pcamp_setting(PDO $db, string $k, string $default = ''): string
    {
        $st = $db->prepare('SELECT v FROM settings WHERE k = ?');
        $st->execute([$k]);
        $v = $st->fetchColumn();
        return ($v === false || $v === null || $v === '') ? $default : (string) $v;
    }

    function pcamp_rows(PDO $db, string $sql, array $p = []): array
    {
        $st = $db->prepare($sql);
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    function pcamp_row(PDO $db, string $sql, array $p = []): ?array
    {
        $st = $db->prepare($sql);
        $st->execute($p);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r === false ? null : $r;
    }

    function pcamp_exec(PDO $db, string $sql, array $p = []): int
    {
        $st = $db->prepare($sql);
        $st->execute($p);
        return $st->rowCount();
    }

    /** The orders table: one row per checkout (made here the first time it's needed). */
    function pcamp_table(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $db->exec("CREATE TABLE IF NOT EXISTS portal_camp_orders (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ref CHAR(20) NOT NULL,
            family_id INT UNSIGNED NOT NULL,
            camp_id INT UNSIGNED NOT NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'draft',
            method VARCHAR(8) NULL,
            items MEDIUMTEXT NOT NULL,
            card_total DECIMAL(8,2) NOT NULL DEFAULT 0,
            cash_total DECIMAL(8,2) NOT NULL DEFAULT 0,
            sibling TINYINT(1) NOT NULL DEFAULT 0,
            scheme_ref VARCHAR(60) NULL,
            stripe_session VARCHAR(255) NULL,
            booking_ids TEXT NULL,
            note TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            booked_at DATETIME NULL,
            emailed_at DATETIME NULL,
            UNIQUE KEY uq_pco_ref (ref),
            INDEX idx_pco_family (family_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done = true;
    }

    /** Is camp booking switched on for this family? */
    function pcamp_enabled(PDO $db, int $familyId): bool
    {
        $mode = strtolower(pcamp_setting($db, 'portal_camps', 'off'));
        if ($mode === 'on') {
            return true;
        }
        if ($mode === 'test') {
            $ids = array_map('intval', preg_split('/[^0-9]+/', pcamp_setting($db, 'portal_camps_families', '')) ?: []);
            return in_array($familyId, $ids, true);
        }
        return false;
    }

    /** The same rates as Ops' camp_rates(). */
    function pcamp_rates(PDO $db): array
    {
        return [
            'card' => (float) pcamp_setting($db, 'camp_day_card', '30'),
            'cash' => (float) pcamp_setting($db, 'camp_day_cash', '27.50'),
            'member' => (float) pcamp_setting($db, 'camp_day_member', '27.50'),
            'member_cash' => (float) pcamp_setting($db, 'camp_day_member_cash', '25'),
            'week' => (float) pcamp_setting($db, 'camp_week', '125'),
            'am' => (float) pcamp_setting($db, 'camp_addon_am', '4'),
            'pm' => (float) pcamp_setting($db, 'camp_addon_pm', '6'),
            'sibling' => max(0.0, min(50.0, (float) pcamp_setting($db, 'portal_camp_sibling_pct', '10'))),
        ];
    }

    /** What a new day costs, as Ops' camp_booking_price() works it out. $method: card (also vouchers) or cash. */
    function pcamp_price(array $r, bool $member, string $method, bool $fullWeek, bool $am, bool $pm): float
    {
        if ($fullWeek) {
            $day = round($r['week'] / 5, 2);
        } elseif ($member) {
            $day = $method === 'cash' ? $r['member_cash'] : $r['member'];
        } else {
            $day = $method === 'cash' ? $r['cash'] : $r['card'];
        }
        return round($day + ($am ? $r['am'] : 0) + ($pm ? $r['pm'] : 0), 2);
    }

    /** What a booking that already exists costs (Ops' camp_booking_price(), for the "Your camp days" list). */
    function pcamp_booking_price(array $r, array $b, bool $member, bool $fullWeek): float
    {
        if (!empty($b['cancelled'])) {
            return 0.0;
        }
        if (array_key_exists('price_override', $b) && $b['price_override'] !== null && $b['price_override'] !== '') {
            return round((float) $b['price_override'], 2);
        }
        if (!empty($b['legacy_id']) && ((float) $b['paid'] > 0.004 || (string) $b['day'] < '2026-10-06')) {
            return round((float) $b['paid'], 2);
        }
        if (!empty($b['free_gift'])) {
            return round((!empty($b['addon_am']) ? $r['am'] : 0) + (!empty($b['addon_pm']) ? $r['pm'] : 0), 2);
        }
        $paidCash = (float) $b['paid'] > 0 && (string) $b['pay_method'] === 'cash';
        return pcamp_price($r, $member, $paidCash ? 'cash' : 'card', $fullWeek, !empty($b['addon_am']), !empty($b['addon_pm']));
    }

    function pcamp_monday(string $day): string
    {
        $n = (int) date('N', strtotime($day));
        return date('Y-m-d', strtotime($day . ' -' . ($n - 1) . ' days'));
    }

    /** £27.50, £125 (whole pounds without the pence) */
    function pcamp_money(float $v): string
    {
        $v = round($v, 2);
        return ($v < 0 ? '-' : '') . '£' . (abs($v - round($v)) < 0.005 ? number_format(abs($v), 0) : number_format(abs($v), 2));
    }

    function pcamp_day_label(string $day, bool $long = false): string
    {
        return date($long ? 'l j F' : 'D j M', strtotime($day));
    }

    /** "Mon 29 Dec + Early Kick-Off + Extra-Time Club" */
    function pcamp_line_label(array $l): string
    {
        return pcamp_day_label((string) $l['day']) . (!empty($l['am']) ? ' + Early Kick-Off' : '') . (!empty($l['pm']) ? ' + Extra-Time Club' : '');
    }

    /** Camps with a day still to book (from tomorrow), each with its Mon–Fri days. */
    function pcamp_open_camps(PDO $db, string $today): array
    {
        $closed = array_flip(array_column(pcamp_rows($db, 'SELECT day FROM camp_closed_dates WHERE day > ?', [$today]), 'day'));
        $out = [];
        foreach (pcamp_rows($db, 'SELECT c.id, c.title, c.live, w.week_start FROM camps c JOIN camp_weeks w ON w.camp_id = c.id
                WHERE w.week_start > DATE_SUB(?, INTERVAL 4 DAY) ORDER BY w.week_start, c.id', [$today]) as $w) {
            $id = (int) $w['id'];
            if (!isset($out[$id])) {
                $out[$id] = ['id' => $id, 'title' => trim((string) $w['title']) !== '' ? trim((string) $w['title']) : 'Holiday camp', 'days' => [], 'open' => 0];
            }
            for ($i = 0; $i < 5; $i++) {
                $d = date('Y-m-d', strtotime($w['week_start'] . " +$i days"));
                if ($d <= $today) {
                    continue;
                }
                $isClosed = isset($closed[$d]);
                $out[$id]['days'][$d] = ['day' => $d, 'week' => (string) $w['week_start'], 'closed' => $isClosed];
                if (!$isClosed) {
                    $out[$id]['open']++;
                }
            }
        }
        foreach ($out as $id => $c) {
            if (!$c['open']) {
                unset($out[$id]);
            } else {
                ksort($out[$id]['days']);
            }
        }
        return array_values($out);
    }

    function pcamp_camp(PDO $db, int $campId, string $today): ?array
    {
        foreach (pcamp_open_camps($db, $today) as $c) {
            if ($c['id'] === $campId) {
                return $c;
            }
        }
        return null;
    }

    /** The family's children, with whether each counts as a member (as Ops' camp_is_member()). */
    function pcamp_kids(PDO $db, int $familyId): array
    {
        $out = [];
        $kids = pcamp_rows($db, 'SELECT id, first_name, last_name, camp_member FROM children WHERE family_id = ? ORDER BY first_name, id', [$familyId]);
        // 22 Dec 2026 (Matt): "if the family is a member they get the member price": one child in a live class, or marked
        // as a camp member, makes every brother and sister a member too (as Ops' camp_is_member()).
        $member = (bool) pcamp_row($db,
            "SELECT 1 AS x FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
             WHERE c.family_id = ? AND e.status = 'active' AND p.status IN ('live','pending') AND p.type = 'class' LIMIT 1", [$familyId]);
        foreach ($kids as $k) {
            $member = $member || !empty($k['camp_member']);
        }
        foreach ($kids as $k) {
            $id = (int) $k['id'];
            $out[$id] = ['id' => $id, 'name' => trim((string) $k['first_name']), 'last' => trim((string) $k['last_name']), 'member' => $member];
        }
        return $out;
    }

    /** Days already booked (not cancelled) for these children between two dates: [child][day] => booking. */
    function pcamp_booked(PDO $db, array $childIds, string $from, string $to): array
    {
        $childIds = array_values(array_filter(array_map('intval', $childIds)));
        if (!$childIds) {
            return [];
        }
        $in = implode(',', $childIds);
        $out = [];
        foreach (pcamp_rows($db, "SELECT * FROM camp_bookings WHERE cancelled = 0 AND child_id IN ($in) AND day BETWEEN ? AND ? ORDER BY day, id", [$from, $to]) as $b) {
            $out[(int) $b['child_id']][(string) $b['day']] = $b;
        }
        return $out;
    }

    /**
     * Price what the parent ticked. $post: day[child][] = Y-m-d, am[child][] and pm[child][] = days with Early Kick-Off / Extra-Time Club.
     * Returns lines (child, name, day, am, pm, member, full_week, card, cash, card_full) and totals.
     */
    function pcamp_quote(PDO $db, array $camp, array $kids, array $post): array
    {
        $r = pcamp_rates($db);
        $days = $camp['days'];
        $dayKeys = array_keys($days);
        $from = pcamp_monday((string) reset($dayKeys));
        $to = (string) end($dayKeys);
        $booked = pcamp_booked($db, array_keys($kids), $from, $to);
        $picked = [];
        foreach ((array) ($post['day'] ?? []) as $cid => $list) {
            $cid = (int) $cid;
            if (!isset($kids[$cid]) || !is_array($list)) {
                continue;
            }
            foreach (array_unique(array_map('strval', $list)) as $d) {
                if (isset($days[$d]) && !$days[$d]['closed'] && !isset($booked[$cid][$d])) {
                    $picked[$cid][$d] = true;
                }
            }
        }
        $lines = [];
        foreach ($picked as $cid => $set) {
            ksort($set);
            $am = array_flip(array_map('strval', (array) ($post['am'][$cid] ?? [])));
            $pm = array_flip(array_map('strval', (array) ($post['pm'][$cid] ?? [])));
            foreach (array_keys($set) as $d) {
                // A full week: every day Mon–Fri booked, counting days already booked
                $mon = pcamp_monday($d);
                $n = 0;
                for ($i = 0; $i < 5; $i++) {
                    $x = date('Y-m-d', strtotime($mon . " +$i days"));
                    $n += (isset($set[$x]) || isset($booked[$cid][$x])) ? 1 : 0;
                }
                $fw = $n >= 5;
                $a = isset($am[$d]);
                $p = isset($pm[$d]);
                $card = pcamp_price($r, $kids[$cid]['member'], 'card', $fw, $a, $p);
                $lines[] = ['child' => $cid, 'name' => $kids[$cid]['name'], 'day' => $d, 'am' => $a ? 1 : 0, 'pm' => $p ? 1 : 0,
                    'member' => $kids[$cid]['member'] ? 1 : 0, 'full_week' => $fw ? 1 : 0, 'card_full' => $card, 'card' => $card,
                    'cash' => pcamp_price($r, $kids[$cid]['member'], 'cash', $fw, $a, $p)];
            }
        }
        $sibling = count(array_unique(array_column($lines, 'child'))) >= 2 && $r['sibling'] > 0;
        if ($sibling) {
            foreach ($lines as $i => $l) {
                $lines[$i]['card'] = round($l['card_full'] * (100 - $r['sibling']) / 100, 2);
            }
        }
        usort($lines, function ($a, $b) {
            return [$a['day'], $a['name']] <=> [$b['day'], $b['name']];
        });
        return [
            'lines' => $lines,
            'card' => round(array_sum(array_column($lines, 'card')), 2),
            'card_full' => round(array_sum(array_column($lines, 'card_full')), 2),
            'cash' => round(array_sum(array_column($lines, 'cash')), 2),
            'sibling' => $sibling,
            'pct' => $r['sibling'],
            'first' => $lines ? $lines[0]['day'] : '',
        ];
    }

    function pcamp_order_create(PDO $db, int $familyId, int $campId, array $q): string
    {
        pcamp_table($db);
        $ref = bin2hex(random_bytes(10));
        pcamp_exec($db, 'INSERT INTO portal_camp_orders (ref, family_id, camp_id, status, items, card_total, cash_total, sibling) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$ref, $familyId, $campId, 'draft', json_encode($q['lines']), $q['card'], $q['cash'], $q['sibling'] ? 1 : 0]);
        return $ref;
    }

    /** An order, with its lines decoded. Pass the family to make sure it's theirs. */
    function pcamp_order(PDO $db, string $ref, ?int $familyId = null): ?array
    {
        if (!preg_match('/^[a-f0-9]{20}$/', $ref)) {
            return null;
        }
        pcamp_table($db);
        $o = pcamp_row($db, 'SELECT * FROM portal_camp_orders WHERE ref = ?', [$ref]);
        if (!$o || ($familyId !== null && (int) $o['family_id'] !== $familyId)) {
            return null;
        }
        $o['lines'] = json_decode((string) $o['items'], true) ?: [];
        return $o;
    }

    /** Count Mon–Fri days from today up to the day before $day (the days a payment has to reach us). */
    function pcamp_working_days_before(string $today, string $day): int
    {
        $n = 0;
        for ($t = strtotime($today); $t < strtotime($day); $t = strtotime('+1 day', $t)) {
            $n += (int) date('N', $t) <= 5 ? 1 : 0;
        }
        return $n;
    }

    /** A family who has been to camp before or has a child in a class can pay on the day; new families pay in advance. */
    function pcamp_known_family(PDO $db, int $familyId, array $kids, string $today): bool
    {
        foreach ($kids as $k) {
            if (!empty($k['member'])) {
                return true;
            }
        }
        return (bool) pcamp_row($db, 'SELECT 1 AS x FROM camp_bookings WHERE family_id = ? AND cancelled = 0 AND day < ? LIMIT 1', [$familyId, $today]);
    }

    /** Which ways to pay this order allows, with a reason for each one that's not allowed. */
    function pcamp_methods(PDO $db, int $familyId, array $kids, array $order, string $today, bool $stripeReady): array
    {
        $first = $order['lines'] ? (string) $order['lines'][0]['day'] : '';
        foreach ($order['lines'] as $l) {
            if ($first === '' || $l['day'] < $first) {
                $first = (string) $l['day'];
            }
        }
        $known = pcamp_known_family($db, $familyId, $kids, $today);
        $daysAway = $first !== '' ? (int) round((strtotime($first) - strtotime($today)) / 86400) : 0;
        $out = [
            'card' => $stripeReady,
            'day' => $known,
            'ccv' => $daysAway >= 2,
            'tfc' => pcamp_working_days_before($today, $first) >= 3,
            'known' => $known,
            'first' => $first,
        ];
        return $out;
    }

    function pcamp_note(PDO $db, int $familyId, string $body): void
    {
        pcamp_exec($db, "INSERT INTO notes (related_type, related_id, body, author_name) VALUES ('family', ?, ?, 'Parent account')", [$familyId, $body]);
    }

    /**
     * Book the order's days into Ops. $method: card (paid online: needs $opt['paid'] = true), day (pay on the day),
     * ccv (childcare vouchers) or tfc (Tax-Free Childcare; $opt['scheme_ref'] = their payment reference).
     * Safe to call twice (the Stripe webhook and the parent's return can both arrive): the second call does nothing.
     */
    function pcamp_book(PDO $db, string $ref, string $method, array $opt = []): array
    {
        if (!in_array($method, ['card', 'day', 'ccv', 'tfc'], true)) {
            return ['ok' => false, 'error' => 'method'];
        }
        if ($method === 'card' && empty($opt['paid'])) {
            return ['ok' => false, 'error' => 'not paid'];
        }
        pcamp_table($db);
        $own = !$db->inTransaction();
        if ($own) {
            $db->beginTransaction();
        }
        try {
            $o = pcamp_row($db, 'SELECT * FROM portal_camp_orders WHERE ref = ? FOR UPDATE', [$ref]);
            if (!$o) {
                throw new RuntimeException('no order');
            }
            if ($o['status'] === 'booked') {
                if ($own) {
                    $db->commit();
                }
                return ['ok' => true, 'already' => true, 'order' => $o, 'booked' => [], 'skipped' => []];
            }
            $fid = (int) $o['family_id'];
            $lines = json_decode((string) $o['items'], true) ?: [];
            $closed = array_flip(array_column(pcamp_rows($db, 'SELECT day FROM camp_closed_dates'), 'day'));
            $kidIds = array_column(pcamp_rows($db, 'SELECT id FROM children WHERE family_id = ?', [$fid]), 'id');
            $kidIds = array_map('intval', $kidIds);
            $sibling = !empty($o['sibling']) && $method !== 'day';
            $paidNow = $method === 'card';
            $booked = $skipped = $ids = [];
            foreach ($lines as $l) {
                $cid = (int) $l['child'];
                $d = (string) $l['day'];
                $price = $sibling ? (float) $l['card'] : ($method === 'day' ? null : (float) $l['card_full']);
                $taken = in_array($cid, $kidIds, true)
                    ? pcamp_row($db, 'SELECT id FROM camp_bookings WHERE child_id = ? AND day = ? AND cancelled = 0 LIMIT 1', [$cid, $d]) : ['id' => 0];
                // Already booked meanwhile (or a child no longer on the account): don't double book. A closed day still books when it's paid for.
                if ($taken || (isset($closed[$d]) && !$paidNow)) {
                    $skipped[] = $l;
                    continue;
                }
                $existing = pcamp_row($db, 'SELECT id FROM camp_bookings WHERE child_id = ? AND day = ? AND cancelled = 1 AND legacy_id IS NULL ORDER BY id DESC LIMIT 1', [$cid, $d]);
                if ($existing) {
                    $bid = (int) $existing['id'];
                    pcamp_exec($db, 'UPDATE camp_bookings SET cancelled = 0, addon_am = ?, addon_pm = ?, family_id = ?, arrived_at = NULL, absent = 0, updated_at = NOW() WHERE id = ?',
                        [(int) $l['am'], (int) $l['pm'], $fid, $bid]);
                } else {
                    pcamp_exec($db, 'INSERT INTO camp_bookings (day, child_id, family_id, addon_am, addon_pm) VALUES (?, ?, ?, ?, ?)', [$d, $cid, $fid, (int) $l['am'], (int) $l['pm']]);
                    $bid = (int) $db->lastInsertId();
                }
                if ($sibling) {
                    pcamp_exec($db, "UPDATE camp_bookings SET price_override = ?, price_reason = 'Sibling discount', price_note = ?, price_set_at = NOW() WHERE id = ?",
                        [(float) $l['card'], 'Parent account: ' . rtrim(rtrim(number_format((float) pcamp_rates($db)['sibling'], 2), '0'), '.') . '% off for brothers and sisters', $bid]);
                }
                if ($paidNow) {
                    // paid from what this booking had already (a put-back day keeps what was paid on it)
                    pcamp_exec($db, "UPDATE camp_bookings SET paid = paid + ?, pay_method = 'card', paid_when = 'prior', updated_at = NOW() WHERE id = ?", [(float) $price, $bid]);
                }
                $l['booking'] = $bid;
                $booked[] = $l;
                $ids[] = $bid;
            }
            $paidTotal = $paidNow ? round(array_sum(array_map(function ($l) use ($sibling) {
                return $sibling ? (float) $l['card'] : (float) $l['card_full'];
            }, $booked)), 2) : 0.0;
            $toCredit = $paidNow ? round(array_sum(array_map(function ($l) use ($sibling) {
                return $sibling ? (float) $l['card'] : (float) $l['card_full'];
            }, $skipped)), 2) : 0.0;
            $now = date('Y-m-d H:i:s');
            $lineText = implode("\n", array_map(function ($l) use ($sibling, $method) {
                $p = $method === 'day' ? '' : ' ' . pcamp_money($sibling ? (float) $l['card'] : (float) $l['card_full']);
                return $l['name'] . ' ' . pcamp_line_label($l) . $p;
            }, $booked));
            if ($paidNow && $booked) {
                pcamp_exec($db, 'INSERT INTO camp_ledger (family_id, at, items, value, method) VALUES (?, ?, ?, ?, ?)',
                    [$fid, $now, $lineText . "\n\nTotal paid: " . pcamp_money($paidTotal) . "\nCard, online in the parent account" . ($sibling ? ' (10% sibling discount)' : ''), $paidTotal, 'card']);
            }
            if ($toCredit > 0.004) {
                pcamp_exec($db, 'UPDATE families SET camp_credit = camp_credit + ? WHERE id = ?', [$toCredit, $fid]);
                pcamp_exec($db, 'INSERT INTO camp_ledger (family_id, at, items, value, method) VALUES (?, ?, ?, ?, ?)',
                    [$fid, $now, 'Added to account: ' . pcamp_money($toCredit) . ' (paid online in the parent account for days that were already booked)', $toCredit, 'card']);
            }
            $how = [
                'card' => 'Paid ' . pcamp_money($paidTotal) . ' by card online' . ($toCredit > 0.004 ? '; ' . pcamp_money($toCredit) . ' added to their camp account for days already booked' : ''),
                'day' => 'To pay on the day',
                'ccv' => 'Paying by childcare vouchers (' . pcamp_money(round(array_sum(array_column($booked, $sibling ? 'card' : 'card_full')), 2)) . ')',
                'tfc' => 'Paying by Tax-Free Childcare (' . pcamp_money(round(array_sum(array_column($booked, $sibling ? 'card' : 'card_full')), 2)) . ')'
                    . (trim((string) ($opt['scheme_ref'] ?? '')) !== '' ? ', reference ' . trim((string) $opt['scheme_ref']) : ''),
            ][$method];
            $camp = pcamp_row($db, 'SELECT title FROM camps WHERE id = ?', [(int) $o['camp_id']]);
            if ($booked || $skipped) {
                pcamp_note($db, $fid, 'Booked camp days in the parent account' . ($camp ? ' (' . $camp['title'] . ')' : '') . ":\n" . ($lineText !== '' ? $lineText : 'None')
                    . "\n" . $how . ($skipped ? "\nNot booked (already booked or closed): " . implode(', ', array_map(function ($l) {
                        return $l['name'] . ' ' . pcamp_day_label((string) $l['day']);
                    }, $skipped)) : '') . ($sibling ? "\n10% sibling discount saved on each day." : ''));
            }
            pcamp_exec($db, "UPDATE portal_camp_orders SET status = 'booked', method = ?, booking_ids = ?, booked_at = NOW(), scheme_ref = ?, stripe_session = COALESCE(?, stripe_session), note = ? WHERE id = ?",
                [$method, json_encode($ids), trim((string) ($opt['scheme_ref'] ?? '')) !== '' ? substr(trim((string) $opt['scheme_ref']), 0, 60) : null,
                 isset($opt['session']) ? (string) $opt['session'] : null, $skipped ? json_encode(['skipped' => $skipped, 'credit' => $toCredit]) : null, (int) $o['id']]);
            if ($own) {
                $db->commit();
                try {
                    pcamp_send_confirmation($db, $ref);
                } catch (Throwable $ex) {
                    error_log('portal camps email: ' . $ex->getMessage());
                }
            }
            $o['status'] = 'booked';
            $o['method'] = $method;
            return ['ok' => true, 'already' => false, 'order' => $o, 'booked' => $booked, 'skipped' => $skipped, 'paid' => $paidTotal, 'credit' => $toCredit];
        } catch (Throwable $ex) {
            if ($own && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $ex;
        }
    }

    /* ---------- Stripe (the key is Ops' own, Admin → Online booking) ---------- */

    function pcamp_stripe(PDO $db, string $method, string $path, array $params = []): array
    {
        if (function_exists('ops_is_test') && ops_is_test()) {
            throw new RuntimeException('Card payments are switched off on the test copy.');
        }
        $key = pcamp_setting($db, 'stripe_secret');
        if ($key === '') {
            throw new RuntimeException('Stripe is not set up');
        }
        $base = 'https://api.stripe.com/v1/';
        $test = pcamp_setting($db, 'pcamp_stripe_base');
        if ($test !== '' && strpos($test, 'http://127.0.0.1:') === 0) {
            $base = $test; // local tests only
        }
        $ch = curl_init($base . ltrim($path, '/') . ($method === 'GET' && $params ? '?' . http_build_query($params) : ''));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_USERPWD => $key . ':',
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => ['Stripe-Version: 2024-06-20'],
        ]);
        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        }
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            throw new RuntimeException('Could not reach Stripe: ' . $err);
        }
        $j = json_decode((string) $body, true) ?: [];
        if ($code >= 400) {
            throw new RuntimeException('Stripe: ' . (isset($j['error']['message']) ? $j['error']['message'] : "error $code"));
        }
        return $j;
    }

    function pcamp_stripe_ready(PDO $db): bool
    {
        return pcamp_setting($db, 'stripe_secret') !== '';
    }

    /** A Stripe Checkout page for the order, at the card price. Returns its address. */
    function pcamp_checkout(PDO $db, array $order, string $email, string $site): string
    {
        $p = [
            'mode' => 'payment',
            'client_reference_id' => 'pcamp-' . $order['ref'],
            'success_url' => $site . '/account/camps/paid/' . $order['ref'] . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $site . '/account/camps/order/' . $order['ref'],
            'expires_at' => time() + 31 * 60,
            'metadata' => ['kind' => 'camp', 'ref' => $order['ref'], 'family_id' => (string) $order['family_id']],
            'payment_intent_data' => ['description' => 'Catalan camp booking ' . $order['ref'], 'metadata' => ['kind' => 'camp', 'ref' => $order['ref']]],
            'line_items' => [],
        ];
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $p['customer_email'] = $email;
        }
        foreach ($order['lines'] as $l) {
            $p['line_items'][] = ['quantity' => 1, 'price_data' => ['currency' => 'gbp', 'unit_amount' => (int) round((float) $l['card'] * 100),
                'product_data' => ['name' => 'Camp: ' . $l['name'] . ', ' . pcamp_line_label($l) . (!empty($order['sibling']) ? ' (sibling discount)' : '')]]];
        }
        $s = pcamp_stripe($db, 'POST', 'checkout/sessions', $p);
        pcamp_exec($db, "UPDATE portal_camp_orders SET status = 'pending', method = 'card', stripe_session = ? WHERE id = ? AND status <> 'booked'", [(string) $s['id'], (int) $order['id']]);
        return (string) $s['url'];
    }

    /**
     * A finished Stripe Checkout (from the webhook, or the parent coming back): book and record the payment.
     * Returns true if it was one of ours and is now booked.
     */
    function pcamp_settle_session(PDO $db, array $s): bool
    {
        $cref = (string) ($s['client_reference_id'] ?? '');
        if (strpos($cref, 'pcamp-') !== 0) {
            return false;
        }
        $o = pcamp_order($db, substr($cref, 6));
        if (!$o || ($s['payment_status'] ?? '') !== 'paid') {
            return false;
        }
        if ($o['status'] === 'booked') {
            return true;
        }
        $expect = (int) round((float) $o['card_total'] * 100);
        $got = (int) ($s['amount_total'] ?? 0);
        $r = pcamp_book($db, (string) $o['ref'], 'card', ['paid' => true, 'session' => (string) ($s['id'] ?? '')]);
        if ($got !== $expect) {
            pcamp_note($db, (int) $o['family_id'], 'Parent account camp booking ' . $o['ref'] . ': Stripe took ' . pcamp_money($got / 100) . ' but the booking came to ' . pcamp_money($expect / 100) . '. Please check.');
        }
        return !empty($r['ok']);
    }

    /** What a booked order booked, didn't book (already booked), put on the camp account and took by card. */
    function pcamp_result(array $o): array
    {
        $note = json_decode((string) ($o['note'] ?? ''), true) ?: [];
        $skipped = isset($note['skipped']) && is_array($note['skipped']) ? $note['skipped'] : [];
        $skipKeys = [];
        foreach ($skipped as $l) {
            $skipKeys[$l['child'] . '|' . $l['day']] = true;
        }
        $lines = isset($o['lines']) && is_array($o['lines']) ? $o['lines'] : (json_decode((string) ($o['items'] ?? ''), true) ?: []);
        $booked = array_values(array_filter($lines, function ($l) use ($skipKeys) {
            return !isset($skipKeys[$l['child'] . '|' . $l['day']]);
        }));
        $sib = !empty($o['sibling']) && $o['method'] !== 'day';
        $card = round(array_sum(array_column($booked, $sib ? 'card' : 'card_full')), 2);
        return ['booked' => $booked, 'skipped' => $skipped, 'credit' => isset($note['credit']) ? (float) $note['credit'] : 0.0,
            'card' => $card, 'card_full' => round(array_sum(array_column($booked, 'card_full')), 2), 'cash' => round(array_sum(array_column($booked, 'cash')), 2),
            'paid' => $o['method'] === 'card' ? $card : 0.0];
    }

    /** How it's being paid, in words (the done page and the email). */
    function pcamp_pay_text(array $o, array $r): array
    {
        switch ((string) $o['method']) {
            case 'card':
                return ['Paid ' . pcamp_money($r['paid']) . ' by card. Thank you!'];
            case 'day':
                return ['To pay on the day: ' . pcamp_money($r['cash']) . ' in cash, or ' . pcamp_money($r['card_full']) . ' by card.'
                    . (!empty($o['sibling']) ? ' Brothers and sisters get 10% off when you pay.' : '')];
            case 'ccv':
                return ['Please send ' . pcamp_money($r['card']) . ' by childcare vouchers.',
                    'Find Catalan Soccer on your voucher scheme’s website and send the payment at least 48 hours before camp, so it clears in time.',
                    'Childcare voucher payments can’t be refunded.'];
            default:
                return ['Please send ' . pcamp_money($r['card']) . ' by Tax-Free Childcare.',
                    'Sign in to your childcare account on GOV.UK, add us as a provider (search for Catalan Soccer, or our postcode LS4 2AW), and send the payment at least 3 working days before camp.'
                    . (trim((string) $o['scheme_ref']) === '' ? ' Then reply to this email with your child’s payment reference, so we can match it.' : ' Your payment reference: ' . trim((string) $o['scheme_ref']) . '.'),
                    'Tax-Free Childcare payments can’t be refunded.'];
        }
    }

    function pcamp_names(array $names): string
    {
        $names = array_values(array_unique(array_filter(array_map('strval', $names))));
        if (count($names) < 2) {
            return (string) ($names[0] ?? '');
        }
        $last = array_pop($names);
        return implode(', ', $names) . ' and ' . $last;
    }

    /** The confirmation email to both parents, sent once per order (whichever of the webhook or the parent gets here first). */
    function pcamp_send_confirmation(PDO $db, string $ref): bool
    {
        $o = pcamp_order($db, $ref);
        if (!$o || $o['status'] !== 'booked' || $o['emailed_at'] !== null) {
            return false;
        }
        if (pcamp_exec($db, 'UPDATE portal_camp_orders SET emailed_at = NOW() WHERE id = ? AND emailed_at IS NULL', [(int) $o['id']]) !== 1) {
            return false;
        }
        $r = pcamp_result($o);
        if (!$r['booked']) {
            return false;
        }
        $fam = pcamp_row($db, 'SELECT name, email, email2 FROM families WHERE id = ?', [(int) $o['family_id']]);
        $camp = pcamp_row($db, 'SELECT title FROM camps WHERE id = ?', [(int) $o['camp_id']]);
        if (!$fam) {
            return false;
        }
        $by = [];
        foreach ($r['booked'] as $l) {
            $by[$l['name']][] = '- ' . pcamp_line_label($l);
        }
        $first = trim((string) strtok(trim((string) $fam['name']), ' '));
        $body = 'Hi ' . ($first !== '' ? $first : 'there') . ",\n\n" . 'Thanks for booking ' . ($camp ? trim((string) $camp['title']) : 'camp') . ". Here's what's booked:\n\n";
        foreach ($by as $n => $ls) {
            $body .= $n . "\n" . implode("\n", $ls) . "\n\n";
        }
        if ($r['skipped']) {
            $body .= 'Already booked, so not booked again: ' . implode(', ', array_map(function ($l) {
                return $l['name'] . ' ' . pcamp_day_label((string) $l['day']);
            }, $r['skipped'])) . '.' . ($r['credit'] > 0.004 ? ' The ' . pcamp_money($r['credit']) . ' paid for them is on your camp account for next time.' : '') . "\n\n";
        }
        $site = 'https://www.catalansoccer.com';
        $body .= implode("\n", pcamp_pay_text($o, $r)) . "\n\n"
            . "Camp runs 10am to 3pm (Early Kick-Off from 9am, Extra-Time Club until 5pm) at Goals Leeds, Redcote Lane, Leeds LS4 2AW.\n"
            . "Please bring a water bottle, a packed lunch, and clothes with your child's name in them.\n\n"
            . "Need to change a day? Email inbox@catalansoccer.com. Moving a day in the same week is free, and so is cancelling with 5 or more working days' notice.\n\n"
            . 'Your camp days: ' . $site . "/account/camps\n\n"
            . "See you at camp,\nThe Catalan Soccer Team\n07378 342588\n";
        $from = pcamp_setting($db, 'dt_mail_from', 'inbox@catalansoccer.com');
        $headers = "From: Catalan Soccer <$from>\r\nReply-To: inbox@catalansoccer.com\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
        $subject = 'Camp booked for ' . pcamp_names(array_keys($by));
        $sent = false;
        $to = [];
        foreach ([(string) $fam['email'], (string) $fam['email2']] as $e) {
            $e = strtolower(trim($e));
            if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL) && !in_array($e, $to, true)) {
                $to[] = $e;
            }
        }
        foreach ($to as $e) {
            $ok = @mail($e, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-f' . $from);
            $sent = $sent || $ok;
            if (!$ok) {
                error_log('portal camps: email to ' . $e . ' failed');
            }
        }
        return $sent;
    }

    /** The family's camp days from today on, with what's still to pay on each. */
    function pcamp_family_days(PDO $db, int $familyId, array $kids, string $today): array
    {
        $r = pcamp_rates($db);
        $rows = pcamp_rows($db, 'SELECT b.*, c.first_name FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id
            WHERE b.family_id = ? AND b.cancelled = 0 AND b.day >= ? ORDER BY b.day, c.first_name LIMIT 200', [$familyId, $today]);
        $weeks = [];
        foreach ($rows as $b) {
            $weeks[(int) $b['child_id'] . '|' . pcamp_monday((string) $b['day'])][] = 1;
        }
        $out = [];
        foreach ($rows as $b) {
            $cid = (int) $b['child_id'];
            $member = isset($kids[$cid]) ? !empty($kids[$cid]['member']) : false;
            $fw = empty($b['legacy_id']) && count($weeks[$cid . '|' . pcamp_monday((string) $b['day'])]) >= 5;
            $price = pcamp_booking_price($r, $b, $member, $fw);
            $owed = max(0.0, round($price - (float) $b['paid'], 2));
            $cashOwed = $owed;
            if ($owed > 0.004 && (float) $b['paid'] < 0.005 && ($b['price_override'] ?? null) === null && empty($b['legacy_id']) && empty($b['free_gift'])) {
                $cashOwed = pcamp_price($r, $member, 'cash', $fw, !empty($b['addon_am']), !empty($b['addon_pm']));
            }
            $out[] = ['id' => (int) $b['id'], 'child' => $cid, 'name' => (string) $b['first_name'], 'day' => (string) $b['day'],
                'am' => (int) $b['addon_am'], 'pm' => (int) $b['addon_pm'], 'owed' => $owed, 'owed_cash' => $cashOwed];
        }
        return $out;
    }
}
