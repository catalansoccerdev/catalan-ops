<?php
declare(strict_types=1);

/*
 * Online shop (catalansoccer.com/shop) joined to Ops Kit (17 Nov 2026).
 * The shop writes each paid order into shop_orders (and has already taken the items out of stock).
 * Ops then puts it on the family's account: kit orders marked Ready to collect + a paid invoice + a note.
 * If the email/phone doesn't match exactly one family, the order goes on the Kit > Online shop "To match" list.
 */

/** Lowercased, trimmed email, or '' */
function kitshop_email(?string $e): string
{
    return mb_strtolower(trim((string) $e));
}

/** The last 9 digits of a UK phone number (drops 0 / +44), or '' if too short. */
function kitshop_phone_key(?string $p): string
{
    $d = preg_replace('/\D+/', '', (string) $p);
    return strlen($d) >= 9 ? substr($d, -9) : '';
}

/** Family ids that match the order's email, or failing that its phone. */
function kitshop_candidates(array $so): array
{
    $email = kitshop_email($so['email'] ?? '');
    if ($email !== '') {
        $ids = array_map('intval', array_column(Db::all(
            "SELECT id FROM families WHERE kind = 'parent' AND (LOWER(TRIM(email)) = ? OR LOWER(TRIM(email2)) = ?)",
            [$email, $email]
        ), 'id'));
        if ($ids) {
            return array_values(array_unique($ids));
        }
    }
    $key = kitshop_phone_key($so['phone'] ?? '');
    if ($key !== '') {
        $rows = Db::all(
            "SELECT id, phone, phone2 FROM families WHERE kind = 'parent'
             AND (REPLACE(REPLACE(phone, ' ', ''), '-', '') LIKE ? OR REPLACE(REPLACE(phone2, ' ', ''), '-', '') LIKE ?)",
            ['%' . $key, '%' . $key]
        );
        $ids = [];
        foreach ($rows as $r) {
            if (kitshop_phone_key($r['phone']) === $key || kitshop_phone_key($r['phone2']) === $key) {
                $ids[] = (int) $r['id'];
            }
        }
        return array_values(array_unique($ids));
    }
    return [];
}

/** Decode the order's items: ['kit' => [...lines for kit_orders], 'lines' => [...lines as bought]] */
function kitshop_items(array $so): array
{
    $d = json_decode((string) $so['items'], true);
    return ['kit' => $d['kit'] ?? [], 'lines' => $d['lines'] ?? []];
}

/** "2 × Catalan Training Tee (YM), Catalan Full Kit Bundle (Tee YM · Shorts YM · Odd Socks YS)" */
function kitshop_summary(array $so): string
{
    $bits = [];
    foreach (kitshop_items($so)['lines'] as $l) {
        $bits[] = ((int) ($l['qty'] ?? 1) > 1 ? (int) $l['qty'] . ' × ' : '') . ($l['name'] ?? 'Item') . (!empty($l['size']) ? ' (' . $l['size'] . ')' : '');
    }
    return implode(', ', $bits);
}

/** The child the kit is for: the family's child whose first name matches the player's name, if exactly one does. */
function kitshop_child(int $familyId, ?string $player): ?int
{
    $first = mb_strtolower(trim((string) strtok(trim((string) $player), ' ')));
    if ($first === '') {
        return null;
    }
    $ids = array_column(Db::all('SELECT id FROM children WHERE family_id = ? AND LOWER(TRIM(first_name)) = ?', [$familyId, $first]), 'id');
    return count($ids) === 1 ? (int) $ids[0] : null;
}

/** Put a shop order on a family's account: kit orders, a paid invoice and a note. Call inside a transaction. */
function kitshop_attach(array $so, int $familyId, ?int $userId): int
{
    $childId = kitshop_child($familyId, $so['player_name']);
    $paidOn = $so['paid_at'] ? substr((string) $so['paid_at'], 0, 10) : date('Y-m-d');
    $total = round((float) $so['total'], 2);
    $summary = kitshop_summary($so);

    // kit orders: already there (from the To match list) → move them to the family; otherwise create them
    if (Db::value('SELECT COUNT(*) FROM kit_orders WHERE shop_order_id = ?', [(int) $so['shop_order_id']])) {
        Db::run('UPDATE kit_orders SET family_id = ?, child_id = ? WHERE shop_order_id = ?', [$familyId, $childId, (int) $so['shop_order_id']]);
    } else {
        kitshop_create_kit_orders($so, $familyId, $childId);
    }

    $invoiceId = invoice_create([
        'family_id' => $familyId, 'programme_id' => null, 'enrolment_id' => null,
        'description' => mb_substr('Online shop order #' . (int) $so['shop_order_id'] . ': ' . $summary, 0, 250),
        'total' => $total, 'method' => 'CARD', 'issued_on' => $paidOn,
        'notes' => 'Paid online by card through the Catalan shop (Stripe).',
    ]);
    if ($total > 0) {
        Db::insert('invoice_payments', ['invoice_id' => $invoiceId, 'amount' => $total, 'paid_on' => $paidOn,
            'method' => 'CARD', 'note' => 'Online shop (Stripe)', 'user_id' => $userId]);
        invoice_apply_payment_change($invoiceId, $total);
    }
    Db::run('UPDATE kit_orders SET invoice_id = ? WHERE shop_order_id = ?', [$invoiceId, (int) $so['shop_order_id']]);

    Db::insert('notes', ['related_type' => 'family', 'related_id' => $familyId, 'author_name' => 'Online shop', 'user_id' => $userId,
        'body' => mb_substr('Online shop order #' . (int) $so['shop_order_id'] . ' (' . money($total) . ', paid by card): ' . $summary
            . ($so['player_name'] ? '. Player: ' . $so['player_name'] : '') . '. Ready to collect at their Catalan class.', 0, 2000)]);

    Db::run("UPDATE shop_orders SET status = 'matched', family_id = ?, invoice_id = ?, matched_by = ?, processed_at = NOW() WHERE id = ?",
        [$familyId, $invoiceId, $userId, (int) $so['id']]);
    try {
        audit('shop_order_matched', 'family', $familyId, ['shop_order_id' => (int) $so['shop_order_id'], 'invoice_id' => $invoiceId]);
    } catch (Throwable) {
    }
    return $invoiceId;
}

/** One kit order per item. Stock was already taken by the shop, so they go straight to Ready to collect. */
function kitshop_create_kit_orders(array $so, ?int $familyId, ?int $childId): void
{
    $who = trim(($so['customer_name'] ?? '') . ($so['player_name'] ? ' for ' . $so['player_name'] : ''));
    foreach (kitshop_items($so)['kit'] as $k) {
        $pid = (int) ($k['product_id'] ?? 0);
        if (!$pid || !Db::value('SELECT id FROM products WHERE id = ?', [$pid])) {
            continue;
        }
        Db::insert('kit_orders', [
            'family_id' => $familyId, 'child_id' => $childId, 'product_id' => $pid,
            'size' => mb_substr((string) ($k['size'] ?? ''), 0, 30), 'quantity' => max(1, (int) ($k['qty'] ?? 1)),
            'price' => isset($k['price']) && $k['price'] !== null ? round((float) $k['price'], 2) : null,
            'status' => 'ready', 'stock_taken' => 1, 'paid' => 1, 'invoice_id' => null,
            'note' => mb_substr('Online shop #' . (int) $so['shop_order_id'] . ($familyId ? '' : ' · ' . $who . ($so['phone'] ? ' · ' . $so['phone'] : '')), 0, 255),
            'user_id' => null, 'source' => 'shop', 'shop_order_id' => (int) $so['shop_order_id'],
            'bundle' => !empty($k['bundle']) ? mb_substr((string) $k['bundle'], 0, 120) : null,
            'ready_at' => date('Y-m-d H:i:s'),
        ]);
    }
}

/** Handle any new shop orders. Safe to call often: each order is claimed once. Returns how many were handled. */
function kitshop_process(): int
{
    try {
        $new = Db::all("SELECT * FROM shop_orders WHERE status = 'new' ORDER BY id LIMIT 50");
    } catch (Throwable) {
        return 0; // tables not created yet
    }
    $done = 0;
    $pdo = Db::pdo();
    foreach ($new as $so) {
        $claim = $pdo->prepare("UPDATE shop_orders SET status = 'unmatched', processed_at = NOW() WHERE id = ? AND status = 'new'");
        $claim->execute([(int) $so['id']]);
        if ($claim->rowCount() !== 1) {
            continue; // someone else got it
        }
        $pdo->beginTransaction();
        try {
            // Ordered while signed in to the parent account (18 Dec 2026): the shop linked the order to the family
            $known = 0;
            try {
                $known = (int) Db::value(
                    "SELECT l.family_id FROM shop_order_families l JOIN families f ON f.id = l.family_id WHERE l.source = 'kit' AND l.ref = ?",
                    [(string) $so['shop_order_id']]
                );
            } catch (Throwable) {
                // table not made yet
            }
            $ids = $known > 0 ? [$known] : kitshop_candidates($so);
            if (count($ids) === 1) {
                kitshop_attach($so, $ids[0], null);
            } else {
                kitshop_create_kit_orders($so, null, null);
            }
            $pdo->commit();
            $done++;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            error_log('kitshop_process order ' . $so['id'] . ': ' . $ex->getMessage());
            $pdo->prepare("UPDATE shop_orders SET status = 'new', processed_at = NULL WHERE id = ?")->execute([(int) $so['id']]);
        }
    }
    return $done;
}

/** GET /kit/shop/sync — the shop calls this straight after a payment so the order shows in Ops at once. No login: it only files new orders. */
function kit_shop_sync(): void
{
    header('Content-Type: text/plain');
    echo 'ok ' . kitshop_process();
}

/** Families that might be the right one for an unmatched order (by surname, child's first name, email or phone). */
function kitshop_suggestions(array $so): array
{
    $out = [];
    foreach (kitshop_candidates($so) as $id) {
        $out[$id] = true;
    }
    $surname = trim((string) preg_replace('/^.*\s/', '', trim((string) $so['customer_name'])));
    $player = trim((string) $so['player_name']);
    $pFirst = (string) strtok($player, ' ');
    $pLast = trim((string) preg_replace('/^\S+\s*/', '', $player));
    $params = [];
    $or = [];
    if (mb_strlen($surname) >= 2) {
        $or[] = 'f.name LIKE ?';
        $params[] = '%' . $surname . '%';
    }
    if (mb_strlen($pFirst) >= 2) {
        $or[] = 'EXISTS (SELECT 1 FROM children c WHERE c.family_id = f.id AND c.first_name = ?' . ($pLast !== '' ? ' AND c.last_name LIKE ?' : '') . ')';
        $params[] = $pFirst;
        if ($pLast !== '') {
            $params[] = $pLast . '%';
        }
    }
    if ($or) {
        foreach (Db::all("SELECT f.id FROM families f WHERE f.kind = 'parent' AND (" . implode(' OR ', $or) . ') ORDER BY f.id DESC LIMIT 8', $params) as $r) {
            $out[(int) $r['id']] = true;
        }
    }
    if (!$out) {
        return [];
    }
    $ids = array_slice(array_keys($out), 0, 10);
    return Db::all(
        'SELECT f.id, f.name, f.email, f.phone, (SELECT GROUP_CONCAT(c.first_name ORDER BY c.first_name SEPARATOR \', \') FROM children c WHERE c.family_id = f.id) AS kids
         FROM families f WHERE f.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
        $ids
    );
}

/** GET /kit/shop — online shop orders, with the To match list first. */
function kit_shop(): void
{
    Auth::require();
    kitshop_process();
    $unmatched = Db::all("SELECT * FROM shop_orders WHERE status = 'unmatched' ORDER BY id DESC");
    foreach ($unmatched as &$u) {
        $u['suggest'] = kitshop_suggestions($u);
    }
    unset($u);
    $recent = Db::all(
        "SELECT s.*, f.name AS family FROM shop_orders s LEFT JOIN families f ON f.id = s.family_id
         WHERE s.status <> 'unmatched' ORDER BY s.id DESC LIMIT 100"
    );
    render('kit/shop', compact('unmatched', 'recent') + ['title' => 'Online shop orders']);
}

/** POST /kit/shop/{id}/match — put an unmatched shop order on the chosen family's account. */
function kit_shop_match(int $id): void
{
    Auth::require();
    $so = Db::one('SELECT * FROM shop_orders WHERE id = ?', [$id]) ?? not_found();
    if ($so['status'] !== 'unmatched') {
        flash('That order is already on a family\'s account.', 'bad');
        redirect('/kit/shop');
    }
    $raw = trim((string) input('family_id', '')) ?: trim((string) input('family_pick', ''));
    $fid = (int) preg_replace('/\D+/', '', $raw);
    $family = $fid ? Db::one('SELECT id, name FROM families WHERE id = ?', [$fid]) : null;
    if (!$family) {
        flash('Pick a family, or type the family number (the number in its Ops web address).', 'bad');
        redirect('/kit/shop#so' . $id);
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $invoiceId = kitshop_attach($so, (int) $family['id'], Auth::id());
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    flash('Shop order #' . (int) $so['shop_order_id'] . ' is now on ' . $family['name'] . '\'s account (paid invoice #' . $invoiceId . ').');
    redirect('/kit/shop');
}

/** How many shop orders are waiting to be matched (for the Kit tab count). */
function kitshop_unmatched_count(): int
{
    try {
        return (int) Db::value("SELECT COUNT(*) FROM shop_orders WHERE status = 'unmatched'");
    } catch (Throwable) {
        return 0;
    }
}

/** GET /kit/products/{id}/image — the product's first photo from the website shop (Ops only shows its own pictures). 17 Nov 2026 */
function kit_product_image(int $id): void
{
    Auth::require();
    $slug = (string) Db::value('SELECT shop_slug FROM products WHERE id = ?', [$id]);
    $file = $slug !== '' && preg_match('/^[a-z0-9-]+$/', $slug) ? dirname(APP_ROOT) . '/public_html/shop/images/' . $slug . '/1.jpg' : '';
    if ($file === '' || !is_file($file)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: private, max-age=86400');
    readfile($file);
    exit;
}
