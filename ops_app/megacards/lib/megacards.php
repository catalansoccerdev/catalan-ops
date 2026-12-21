<?php
declare(strict_types=1);

const MC_STATUSES = [
    'awaiting_payment' => 'Awaiting payment',
    'paid' => 'Paid',
    'printed' => 'Printed',
    'collected' => 'Collected',
    'cancelled' => 'Cancelled',
];

const MC_DEFAULT_SETTINGS = [
    'shop_open' => '1',
    'price_pence' => '2500',
    'deadline_date' => '2026-12-11',
    'deadline_label' => 'Fri 11 Dec',
    'hero_title' => 'Give them a Mega Card this Christmas',
    'hero_text' => 'Mega-sized collector cards of their football heroes, printed in time for Christmas and handed out at their last Catalan class of term.',
    'collection_text' => "Cards are handed out at your child's last Catalan class before Christmas.",
    'card_size' => '',
    'closed_text' => 'Christmas orders are now closed. Thank you to everyone who ordered.',
    'stripe_payment_link' => '',
    'notify_email' => 'inbox@catalansoccer.com',
    'access_code' => '',
];

const MC_DEFAULT_SECTIONS = [
    ['Legends', 11],
    ['World Cup 2026', 4],
    ['Current stars', 22],
    ['Leeds favourites', 3],
    ['Teams', 3],
];

const MC_MAX_PER_CARD = 20;
const MC_MAX_PER_ORDER = 50;

/* ---------- settings ---------- */

function mc_settings(PDO $db): array
{
    $s = MC_DEFAULT_SETTINGS;
    foreach ($db->query('SELECT setting_key, setting_value FROM mega_card_settings') as $r) {
        if (array_key_exists($r['setting_key'], $s)) {
            $s[$r['setting_key']] = (string)$r['setting_value'];
        }
    }
    return $s;
}

function mc_save_settings(PDO $db, array $in): void
{
    $st = $db->prepare('INSERT INTO mega_card_settings (setting_key, setting_value) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    foreach ($in as $k => $v) {
        if (array_key_exists($k, MC_DEFAULT_SETTINGS)) {
            $st->execute([$k, (string)$v]);
        }
    }
}

/* ---------- members only ---------- */

/** "mega 2176" and "MEGA-2176" are the same code: capitals, spaces and dashes don't matter. */
function mc_code_norm(string $c): string
{
    return strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $c));
}

/** The shop is members-only whenever a members' code is set in the admin. */
function mc_members_only(array $s): bool
{
    return mc_code_norm((string)$s['access_code']) !== '';
}

/** Signed with the code itself, so changing the code in the admin locks everyone out again. */
function mc_member_token(array $s): string
{
    return hash_hmac('sha256', 'member|' . mc_code_norm((string)$s['access_code']), (string)mc_cfg('app_secret'));
}

function mc_is_member(array $s): bool
{
    if (!mc_members_only($s)) {
        return true;
    }
    $t = (string)($_COOKIE['mc_member'] ?? '');
    return $t !== '' && hash_equals(mc_member_token($s), $t);
}

/** Remembers the parent on this device for 60 days. */
function mc_remember_member(array $s): void
{
    $token = mc_member_token($s);
    setcookie('mc_member', $token, [
        'expires' => time() + 60 * 86400,
        'path' => '/megacards',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE['mc_member'] = $token;
}

/** The members' link to put in emails: opens the shop without typing the code. */
function mc_members_link(array $s): string
{
    return mc_shop_base() . '?code=' . rawurlencode(mc_code_norm((string)$s['access_code']));
}

function mc_price(array $s): int
{
    return max(100, (int)$s['price_pence']);
}

function mc_deadline_passed(array $s): bool
{
    if ($s['deadline_date'] === '') {
        return false;
    }
    $end = DateTimeImmutable::createFromFormat('!Y-m-d', $s['deadline_date']);
    if (!$end) {
        return false;
    }
    return new DateTimeImmutable('now') > $end->setTime(23, 59, 59);
}

function mc_shop_open(array $s): bool
{
    return $s['shop_open'] === '1' && !mc_deadline_passed($s);
}

/* ---------- sections and cards ---------- */

function mc_seed_if_empty(PDO $db): void
{
    if ((int)$db->query('SELECT COUNT(*) FROM mega_card_sections')->fetchColumn() > 0) {
        return;
    }
    $catalogue = MC_ROOT . '/seed/catalogue.json';
    if (is_file($catalogue)) {
        mc_import_catalogue($db, json_decode((string)file_get_contents($catalogue), true) ?: []);
        return;
    }
    $db->beginTransaction();
    $sec = $db->prepare('INSERT INTO mega_card_sections (name, sort_order) VALUES (?, ?)');
    $card = $db->prepare("INSERT INTO mega_cards (section_id, name, sort_order) VALUES (?, '', ?)");
    foreach (MC_DEFAULT_SECTIONS as $i => [$name, $slots]) {
        $sec->execute([$name, ($i + 1) * 10]);
        $sid = (int)$db->lastInsertId();
        for ($n = 1; $n <= $slots; $n++) {
            $card->execute([$sid, $n * 10]);
        }
    }
    $db->commit();
}

/** Loads the ready-made card collection (sections, names, subtitles and photos already in the shop's cards folder). */
function mc_import_catalogue(PDO $db, array $cat): void
{
    $db->beginTransaction();
    $sec = $db->prepare('INSERT INTO mega_card_sections (name, sort_order) VALUES (?, ?)');
    $card = $db->prepare('INSERT INTO mega_cards (section_id, name, subtitle, team, image, is_featured, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach (array_values($cat['sections'] ?? []) as $i => $s) {
        $sec->execute([mc_clip((string)$s['name'], 80), ($i + 1) * 10]);
        $sid = (int)$db->lastInsertId();
        foreach (array_values($s['cards'] ?? []) as $n => $c) {
            $img = (string)($c['image'] ?? '');
            $card->execute([$sid, mc_clip((string)$c['name'], 120), mc_clip((string)($c['subtitle'] ?? ''), 120), mc_clip((string)($c['team'] ?? ''), 80),
                mc_valid_image_name($img) ? $img : null, !empty($c['featured']) ? 1 : 0, ($n + 1) * 10]);
        }
    }
    $db->commit();
}

/**
 * Teams on the shop for the team picker: Leeds United first (most of our families), then A to Z,
 * each with how many live cards it has. Cards without a team still show under "All teams".
 */
function mc_teams(array $cards): array
{
    $count = [];
    foreach ($cards as $c) {
        $t = trim((string)($c['team'] ?? ''));
        if ($t !== '') {
            $count[$t] = ($count[$t] ?? 0) + 1;
        }
    }
    uksort($count, function ($a, $b) {
        if ($a === 'Leeds United' || $b === 'Leeds United') {
            return $a === 'Leeds United' ? -1 : 1;
        }
        return strcasecmp($a, $b);
    });
    $out = [];
    foreach ($count as $name => $n) {
        $out[] = ['name' => $name, 'slug' => mc_slug($name), 'count' => $n];
    }
    return $out;
}

/** "Brighton & Hove Albion" -> "brighton-hove-albion": used in the shop's ?team= links. */
function mc_slug(string $s): string
{
    return trim((string)preg_replace('/[^a-z0-9]+/', '-', mc_fold($s)), '-');
}

/** "Cristiano Ronaldo (Eclipse · Real Madrid)": the name with its club or edition, for orders and emails. */
function mc_label(string $name, ?string $subtitle): string
{
    $subtitle = trim((string)$subtitle);
    return $subtitle !== '' ? $name . ' (' . $subtitle . ')' : $name;
}

function mc_sections(PDO $db): array
{
    return $db->query("SELECT s.*,
            (SELECT COUNT(*) FROM mega_cards c WHERE c.section_id = s.id) AS card_count,
            (SELECT COUNT(*) FROM mega_cards c WHERE c.section_id = s.id AND c.is_active = 1
                AND c.image IS NOT NULL AND c.name <> '') AS live_count
        FROM mega_card_sections s ORDER BY s.sort_order, s.id")->fetchAll();
}

function mc_section(PDO $db, int $id): ?array
{
    $st = $db->prepare('SELECT * FROM mega_card_sections WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function mc_cards(PDO $db, bool $liveOnly = false): array
{
    $sql = 'SELECT c.*, s.name AS section_name FROM mega_cards c
        LEFT JOIN mega_card_sections s ON s.id = c.section_id';
    if ($liveOnly) {
        $sql .= " WHERE c.is_active = 1 AND c.image IS NOT NULL AND c.name <> ''";
    }
    $sql .= ' ORDER BY (s.id IS NULL), s.sort_order, s.id, c.sort_order, c.id';
    return $db->query($sql)->fetchAll();
}

function mc_card(PDO $db, int $id): ?array
{
    $st = $db->prepare('SELECT * FROM mega_cards WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function mc_card_live(array $c): bool
{
    return (int)$c['is_active'] === 1 && !empty($c['image']) && trim((string)$c['name']) !== '';
}

/** Why a card is not on the shop yet, or '' if it is. */
function mc_card_gap(array $c): string
{
    $gaps = [];
    if (empty($c['image'])) {
        $gaps[] = 'photo';
    }
    if (trim((string)$c['name']) === '') {
        $gaps[] = 'name';
    }
    if ($gaps) {
        return 'Needs a ' . implode(' and a ', $gaps);
    }
    return (int)$c['is_active'] === 1 ? '' : 'Hidden from the shop';
}

function mc_next_sort(PDO $db, ?int $sectionId): int
{
    $st = $db->prepare('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM mega_cards WHERE section_id <=> ?');
    $st->execute([$sectionId]);
    return (int)$st->fetchColumn();
}

function mc_insert_card(PDO $db, ?int $sectionId, string $name = '', string $subtitle = ''): int
{
    $st = $db->prepare('INSERT INTO mega_cards (section_id, name, subtitle, sort_order) VALUES (?, ?, ?, ?)');
    $st->execute([$sectionId, mc_clip($name, 120), mc_clip($subtitle, 120), mc_next_sort($db, $sectionId)]);
    return (int)$db->lastInsertId();
}

function mc_update_card(PDO $db, int $id, array $d): void
{
    $allowed = ['name', 'subtitle', 'team', 'section_id', 'image', 'is_active', 'is_featured', 'sort_order'];
    $sets = [];
    $vals = [];
    foreach ($d as $k => $v) {
        if (in_array($k, $allowed, true)) {
            $sets[] = "$k = ?";
            $vals[] = $v;
        }
    }
    if (!$sets) {
        return;
    }
    $vals[] = $id;
    $db->prepare('UPDATE mega_cards SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
}

function mc_delete_card(PDO $db, int $id): void
{
    $c = mc_card($db, $id);
    if (!$c) {
        return;
    }
    $db->prepare('DELETE FROM mega_cards WHERE id = ?')->execute([$id]);
    mc_delete_card_image($c['image'] ?? null);
}

function mc_move_card(PDO $db, int $id, int $dir): void
{
    $c = mc_card($db, $id);
    if (!$c) {
        return;
    }
    $op = $dir < 0 ? '<' : '>';
    $ord = $dir < 0 ? 'DESC' : 'ASC';
    $st = $db->prepare("SELECT id, sort_order FROM mega_cards WHERE section_id <=> ?
        AND (sort_order $op ? OR (sort_order = ? AND id $op ?)) ORDER BY sort_order $ord, id $ord LIMIT 1");
    $st->execute([$c['section_id'], $c['sort_order'], $c['sort_order'], $id]);
    $n = $st->fetch();
    if (!$n) {
        return;
    }
    $db->beginTransaction();
    $u = $db->prepare('UPDATE mega_cards SET sort_order = ? WHERE id = ?');
    $a = (int)$c['sort_order'];
    $b = (int)$n['sort_order'];
    if ($a === $b) {
        $b = $a + ($dir < 0 ? -1 : 1);
    }
    $u->execute([$b, $id]);
    $u->execute([$a, $n['id']]);
    $db->commit();
}

function mc_save_section(PDO $db, ?int $id, string $name): void
{
    $name = mc_clip($name, 80);
    if ($name === '') {
        return;
    }
    if ($id) {
        $db->prepare('UPDATE mega_card_sections SET name = ? WHERE id = ?')->execute([$name, $id]);
        return;
    }
    $next = (int)$db->query('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM mega_card_sections')->fetchColumn();
    $db->prepare('INSERT INTO mega_card_sections (name, sort_order) VALUES (?, ?)')->execute([$name, $next]);
}

function mc_move_section(PDO $db, int $id, int $dir): void
{
    $secs = mc_sections($db);
    $ids = array_map(fn($s) => (int)$s['id'], $secs);
    $i = array_search($id, $ids, true);
    $j = $i === false ? false : $i + ($dir < 0 ? -1 : 1);
    if ($i === false || $j < 0 || $j >= count($ids)) {
        return;
    }
    [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
    $u = $db->prepare('UPDATE mega_card_sections SET sort_order = ? WHERE id = ?');
    foreach ($ids as $n => $sid) {
        $u->execute([($n + 1) * 10, $sid]);
    }
}

function mc_delete_section(PDO $db, int $id): void
{
    // Cards in it stay, under "No section", so no photos or names are lost.
    $db->prepare('DELETE FROM mega_card_sections WHERE id = ?')->execute([$id]);
}

/* ---------- orders ---------- */

function mc_order_key(array $order): string
{
    return substr(hash_hmac('sha256', $order['ref'] . '|' . $order['id'] . '|' . $order['created_at'], (string)mc_cfg('app_secret')), 0, 20);
}

/**
 * Validates and saves a new order (awaiting payment). $in: parent_name, email, phone, child_name,
 * class_text, handover, items (card id => qty). Returns [order|null, errors[]].
 */
function mc_create_order(PDO $db, array $in, array $settings): array
{
    if (!mc_shop_open($settings)) {
        return [null, ['Sorry, Mega Cards orders are closed at the moment.']];
    }
    $errors = [];
    $parent = mc_clip((string)($in['parent_name'] ?? ''), 120);
    $email = mc_clip((string)($in['email'] ?? ''), 190);
    $phone = mc_clip((string)($in['phone'] ?? ''), 40);
    $child = mc_clip((string)($in['child_name'] ?? ''), 120);
    $class = mc_clip((string)($in['class_text'] ?? ''), 120);
    $handover = ($in['handover'] ?? 'parent') === 'child' ? 'child' : 'parent';

    if ($parent === '') {
        $errors[] = 'Please add your name.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please add a working email address.';
    }
    if ($child === '') {
        $errors[] = "Please add your child's name.";
    }

    $want = [];
    foreach ((array)($in['items'] ?? []) as $cid => $qty) {
        $cid = (int)$cid;
        $qty = (int)$qty;
        if ($cid > 0 && $qty > 0) {
            $want[$cid] = min(MC_MAX_PER_CARD, $qty);
        }
    }
    $cards = [];
    if ($want) {
        $in_ = implode(',', array_fill(0, count($want), '?'));
        $st = $db->prepare("SELECT c.*, s.name AS section_name FROM mega_cards c
            LEFT JOIN mega_card_sections s ON s.id = c.section_id
            WHERE c.id IN ($in_) AND c.is_active = 1 AND c.image IS NOT NULL AND c.name <> ''");
        $st->execute(array_keys($want));
        foreach ($st->fetchAll() as $c) {
            $cards[(int)$c['id']] = $c;
        }
    }
    $count = 0;
    foreach ($want as $cid => $qty) {
        if (isset($cards[$cid])) {
            $count += $qty;
        }
    }
    if ($count === 0) {
        $errors[] = 'Your basket is empty. Add a design first.';
    } elseif ($count > MC_MAX_PER_ORDER) {
        $errors[] = 'That is a lot of cards! Please order ' . MC_MAX_PER_ORDER . ' or fewer at a time, or call us.';
    }
    if ($errors) {
        return [null, $errors];
    }

    $price = mc_price($settings);
    $db->beginTransaction();
    try {
        $st = $db->prepare('INSERT INTO mega_card_orders
            (ref, parent_name, email, phone, child_name, class_text, handover, status, card_count, unit_price_pence, total_pence, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, \'awaiting_payment\', ?, ?, ?, ?)');
        $st->execute(['tmp-' . bin2hex(random_bytes(6)), $parent, $email, $phone, $child, $class, $handover, $count, $price, $count * $price, mc_now()]);
        $id = (int)$db->lastInsertId();
        $ref = 'MC' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
        $db->prepare('UPDATE mega_card_orders SET ref = ? WHERE id = ?')->execute([$ref, $id]);
        $it = $db->prepare('INSERT INTO mega_card_order_items (order_id, card_id, card_name, card_subtitle, section_name, qty, unit_price_pence)
            VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($want as $cid => $qty) {
            if (!isset($cards[$cid])) {
                continue;
            }
            $c = $cards[$cid];
            $it->execute([$id, $cid, $c['name'], (string)$c['subtitle'], $c['section_name'], $qty, $price]);
        }
        $db->commit();
    } catch (Throwable $ex) {
        $db->rollBack();
        throw $ex;
    }
    return [mc_order($db, $id), []];
}

function mc_order(PDO $db, $idOrRef): ?array
{
    $col = is_int($idOrRef) ? 'id' : 'ref';
    $st = $db->prepare("SELECT * FROM mega_card_orders WHERE $col = ?");
    $st->execute([$idOrRef]);
    $o = $st->fetch();
    if (!$o) {
        return null;
    }
    $it = $db->prepare('SELECT oi.*, c.image FROM mega_card_order_items oi
        LEFT JOIN mega_cards c ON c.id = oi.card_id WHERE oi.order_id = ? ORDER BY oi.id');
    $it->execute([$o['id']]);
    $o['items'] = $it->fetchAll();
    return $o;
}

function mc_items_text(array $items): string
{
    return implode(', ', array_map(fn($i) => mc_label($i['card_name'], $i['card_subtitle'] ?? '') . ((int)$i['qty'] > 1 ? ' ×' . $i['qty'] : ''), $items));
}

function mc_orders(PDO $db, string $status = '', string $q = ''): array
{
    $where = [];
    $vals = [];
    if ($status !== '' && isset(MC_STATUSES[$status])) {
        $where[] = 'o.status = ?';
        $vals[] = $status;
    }
    if ($q !== '') {
        $where[] = '(o.ref LIKE ? OR o.parent_name LIKE ? OR o.child_name LIKE ? OR o.email LIKE ? OR o.class_text LIKE ?)';
        array_push($vals, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
    }
    $sql = "SELECT o.*, GROUP_CONCAT(CONCAT(oi.card_name, IF(oi.card_subtitle <> '', CONCAT(' (', oi.card_subtitle, ')'), ''), IF(oi.qty > 1, CONCAT(' ×', oi.qty), '')) ORDER BY oi.id SEPARATOR ', ') AS items_text
        FROM mega_card_orders o LEFT JOIN mega_card_order_items oi ON oi.order_id = o.id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' GROUP BY o.id ORDER BY o.created_at DESC, o.id DESC';
    $st = $db->prepare($sql);
    $st->execute($vals);
    return $st->fetchAll();
}

function mc_status_counts(PDO $db): array
{
    $c = array_fill_keys(array_keys(MC_STATUSES), 0);
    foreach ($db->query('SELECT status, COUNT(*) n FROM mega_card_orders GROUP BY status') as $r) {
        $c[$r['status']] = (int)$r['n'];
    }
    return $c;
}

function mc_stats(PDO $db): array
{
    $r = $db->query("SELECT COUNT(*) orders, COALESCE(SUM(card_count), 0) cards, COALESCE(SUM(total_pence), 0) revenue
        FROM mega_card_orders WHERE status IN ('paid', 'printed', 'collected')")->fetch();
    $toPrint = (int)$db->query("SELECT COALESCE(SUM(card_count), 0) FROM mega_card_orders WHERE status = 'paid'")->fetchColumn();
    return ['orders' => (int)$r['orders'], 'cards' => (int)$r['cards'], 'revenue' => (int)$r['revenue'], 'to_print' => $toPrint];
}

function mc_set_status(PDO $db, array $ids, string $status): int
{
    if (!isset(MC_STATUSES[$status])) {
        return 0;
    }
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) {
        return 0;
    }
    $stamp = ['paid' => 'paid_at', 'printed' => 'printed_at', 'collected' => 'collected_at'][$status] ?? null;
    $in = implode(',', array_fill(0, count($ids), '?'));
    // staff cancelling an order takes it off Unfinished checkouts and stops its payment link working
    $sql = 'UPDATE mega_card_orders SET status = ?' . ($stamp ? ", $stamp = COALESCE($stamp, ?)" : '') . ($status === 'cancelled' ? ', abandoned_at = NULL' : '') . " WHERE id IN ($in)";
    $vals = $stamp ? array_merge([$status, mc_now()], $ids) : array_merge([$status], $ids);
    $db->prepare($sql)->execute($vals);
    $cnt = $db->prepare("SELECT COUNT(*) FROM mega_card_orders WHERE id IN ($in)");
    $cnt->execute($ids);
    return (int)$cnt->fetchColumn();
}

/** Marks an awaiting order paid. Returns true if it changed (so emails go out once). */
function mc_mark_paid(PDO $db, array $order, ?string $paymentIntent = null): bool
{
    $st = $db->prepare("UPDATE mega_card_orders SET status = 'paid', paid_at = ?, stripe_payment_intent = COALESCE(?, stripe_payment_intent)
        WHERE id = ? AND status IN ('awaiting_payment', 'cancelled')");
    $st->execute([mc_now(), $paymentIntent, $order['id']]);
    return $st->rowCount() > 0;
}

/** The parent came back from Stripe without paying: cancel that attempt so it doesn't clutter the list. */
function mc_cancel_abandoned(PDO $db, array $order): void
{
    $db->prepare("UPDATE mega_card_orders SET status = 'cancelled', abandoned_at = ?,
        staff_note = CONCAT(COALESCE(staff_note, ''), IF(staff_note IS NULL OR staff_note = '', '', '\n'), 'Left the Stripe page without paying.')
        WHERE id = ? AND status = 'awaiting_payment'")->execute([mc_now(), $order['id']]);
}

/* ---------- unfinished checkouts ---------- */

/** Reminders wait this long, so nobody is emailed while they are still on the payment page. */
const MC_REMIND_AFTER_MINUTES = 60;

/** An unpaid attempt the parent can still finish: never paid, and not cancelled by staff. */
function mc_resumable(array $order): bool
{
    return $order['status'] === 'awaiting_payment' || ($order['status'] === 'cancelled' && !empty($order['abandoned_at']));
}

/** The link in the reminder email: opens the payment page for exactly the cards they chose. */
function mc_pay_link(array $order): string
{
    return mc_shop_base() . '?pay=' . rawurlencode($order['ref']) . '&k=' . mc_order_key($order);
}

function mc_family_key(string $email, string $child): string
{
    return strtolower(trim($email)) . '|' . mc_fold(trim($child));
}

/**
 * Families who filled in their details and went to the payment page but have not paid.
 * One row per parent email and child: the latest attempt, with earlier attempts counted.
 * Anyone who has since paid for the same child is left out.
 */
function mc_unfinished(PDO $db): array
{
    $paid = [];
    $paidByEmail = [];
    foreach ($db->query("SELECT ref, email, child_name FROM mega_card_orders WHERE status IN ('paid', 'printed', 'collected') ORDER BY id") as $p) {
        $paid[mc_family_key($p['email'], $p['child_name'])] = true;
        $paidByEmail[strtolower(trim($p['email']))][] = $p['ref'];
    }
    $rows = $db->query("SELECT o.*, GROUP_CONCAT(CONCAT(oi.card_name, IF(oi.card_subtitle <> '', CONCAT(' (', oi.card_subtitle, ')'), ''), IF(oi.qty > 1, CONCAT(' ×', oi.qty), '')) ORDER BY oi.id SEPARATOR ', ') AS items_text
        FROM mega_card_orders o LEFT JOIN mega_card_order_items oi ON oi.order_id = o.id
        WHERE o.status = 'awaiting_payment' OR (o.status = 'cancelled' AND o.abandoned_at IS NOT NULL)
        GROUP BY o.id ORDER BY o.created_at DESC, o.id DESC")->fetchAll();
    $families = [];
    $cutoff = time() - MC_REMIND_AFTER_MINUTES * 60;
    foreach ($rows as $o) {
        $key = mc_family_key($o['email'], $o['child_name']);
        if (isset($paid[$key])) {
            continue;
        }
        if (!isset($families[$key])) {
            $o['attempts'] = 1;
            $o['attempt_ids'] = [(int)$o['id']];
            $o['last_reminded'] = $o['reminded_at'];
            $o['reminders'] = (int)$o['reminder_count'];
            $o['in_progress'] = $o['status'] === 'awaiting_payment' && strtotime($o['created_at']) > $cutoff;
            $o['other_paid'] = $paidByEmail[strtolower(trim($o['email']))] ?? [];
            $families[$key] = $o;
            continue;
        }
        $f = &$families[$key];
        $f['attempts']++;
        $f['attempt_ids'][] = (int)$o['id'];
        $f['reminders'] += (int)$o['reminder_count'];
        if ($o['reminded_at'] && (!$f['last_reminded'] || $o['reminded_at'] > $f['last_reminded'])) {
            $f['last_reminded'] = $o['reminded_at'];
        }
        unset($f);
    }
    return array_values($families);
}

function mc_unfinished_stats(array $rows): array
{
    $s = ['families' => count($rows), 'cards' => 0, 'value' => 0, 'reminded' => 0];
    foreach ($rows as $r) {
        $s['cards'] += (int)$r['card_count'];
        $s['value'] += (int)$r['total_pence'];
        $s['reminded'] += $r['last_reminded'] ? 1 : 0;
    }
    return $s;
}

/** The unfinished row for this order's family, or null if they have paid since or it can't be finished. */
function mc_unfinished_for(PDO $db, array $order): ?array
{
    $key = mc_family_key($order['email'], $order['child_name']);
    foreach (mc_unfinished($db) as $r) {
        if (mc_family_key($r['email'], $r['child_name']) === $key) {
            return $r;
        }
    }
    return null;
}

function mc_mark_reminded(PDO $db, array $order, string $by): void
{
    $note = 'Reminder email sent ' . date('D j M, H:i') . ($by !== '' ? ' by ' . $by : '') . '.';
    $db->prepare("UPDATE mega_card_orders SET reminded_at = ?, reminder_count = reminder_count + 1,
        staff_note = CONCAT(COALESCE(staff_note, ''), IF(staff_note IS NULL OR staff_note = '', '', '\n'), ?)
        WHERE id = ?")->execute([mc_now(), $note, $order['id']]);
}

/** A parent back from the reminder link: the attempt becomes live again so Stripe can be reopened for it. */
function mc_reopen_order(PDO $db, array $order): void
{
    $db->prepare("UPDATE mega_card_orders SET status = 'awaiting_payment'
        WHERE id = ? AND status = 'cancelled' AND abandoned_at IS NOT NULL")->execute([$order['id']]);
}

function mc_unfinished_csv(PDO $db): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="mega-card-unfinished-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Order', 'Started', 'Parent', 'Email', 'Phone', 'Child', 'Class', 'Cards', 'Card count', 'Total', 'Attempts', 'Reminder sent', 'Payment link']);
    foreach (mc_unfinished($db) as $o) {
        fputcsv($out, [
            $o['ref'], $o['created_at'], $o['parent_name'], $o['email'], $o['phone'], $o['child_name'], $o['class_text'],
            $o['items_text'], $o['card_count'], number_format($o['total_pence'] / 100, 2, '.', ''), $o['attempts'],
            (string)$o['last_reminded'], mc_pay_link($o),
        ]);
    }
    fclose($out);
}

function mc_save_note(PDO $db, int $id, string $note): void
{
    $db->prepare('UPDATE mega_card_orders SET staff_note = ? WHERE id = ?')->execute([mb_substr($note, 0, 2000), $id]);
}

/** Paid orders not yet printed, totalled by card. */
function mc_print_run(PDO $db): array
{
    $rows = $db->query("SELECT oi.card_id, oi.card_name, oi.card_subtitle, oi.section_name, SUM(oi.qty) qty, MAX(c.image) image
        FROM mega_card_order_items oi JOIN mega_card_orders o ON o.id = oi.order_id
        LEFT JOIN mega_cards c ON c.id = oi.card_id
        WHERE o.status = 'paid'
        GROUP BY oi.card_id, oi.card_name, oi.card_subtitle, oi.section_name
        ORDER BY oi.section_name, oi.card_name, oi.card_subtitle")->fetchAll();
    $ids = $db->query("SELECT id FROM mega_card_orders WHERE status = 'paid' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    return ['cards' => $rows, 'order_ids' => array_map('intval', $ids)];
}

/** Orders still to hand out, grouped by class. */
function mc_handout(PDO $db): array
{
    $orders = mc_orders($db);
    $groups = [];
    foreach ($orders as $o) {
        if (!in_array($o['status'], ['paid', 'printed'], true)) {
            continue;
        }
        $key = trim((string)$o['class_text']) !== '' ? trim((string)$o['class_text']) : 'Class not given';
        $groups[$key][] = $o;
    }
    uksort($groups, fn($a, $b) => strnatcasecmp($a, $b));
    foreach ($groups as &$g) {
        usort($g, fn($a, $b) => strnatcasecmp($a['child_name'], $b['child_name']));
    }
    return $groups;
}

function mc_csv(PDO $db): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="mega-card-orders-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Order', 'Placed', 'Status', 'Parent', 'Email', 'Phone', 'Child', 'Class', 'Give to', 'Cards', 'Card count', 'Total', 'Paid', 'Printed', 'Collected', 'Note']);
    foreach (mc_orders($db) as $o) {
        fputcsv($out, [
            $o['ref'], $o['created_at'], MC_STATUSES[$o['status']] ?? $o['status'], $o['parent_name'], $o['email'], $o['phone'],
            $o['child_name'], $o['class_text'], $o['handover'] === 'parent' ? 'Parent at pick-up' : 'Child',
            $o['items_text'], $o['card_count'], number_format($o['total_pence'] / 100, 2, '.', ''),
            $o['paid_at'], $o['printed_at'], $o['collected_at'], $o['staff_note'],
        ]);
    }
    fclose($out);
}
