<?php
/*
 * Shop tab (18 Dec 2026): kit and Mega Cards for signed-in parents, plus "Your orders".
 *
 * Matt: "add a shop onto the parent portal for mega cards and kits", using the existing checkouts.
 * The tab shows what's on sale (kit prices and stock from Ops Kit, photos from the shop; Mega Cards designs and
 * price from Ops Mega Cards) and links into catalansoccer.com/shop and /megacards. Both shops recognise the parent
 * (ops_app/portal/shopauth.php), fill in their details and children, and put the order straight on the family.
 * No amounts owed are shown: only shop prices, like the shop itself.
 */

/** The kit shop's folder on the main site (photos and products.json). */
function pa_shop_dir(): string
{
    return dirname(PA_OPS) . '/public_html/shop';
}

/** Kit on sale: Ops Kit products with a shop page, in shop order, with a photo and a price label. */
function pa_shop_kit(): array
{
    $json = @file_get_contents(pa_shop_dir() . '/data/products.json');
    $data = $json ? json_decode($json, true) : null;
    $shop = [];
    foreach ((array) ($data['products'] ?? []) as $p) {
        if (!empty($p['slug'])) {
            $shop[(string) $p['slug']] = $p;
        }
    }
    try {
        $rows = pa_all(
            'SELECT p.id, p.name, p.shop_slug, p.price, p.youth_price, p.active, p.is_bundle,
                    (SELECT COALESCE(SUM(s.quantity), 0) FROM product_stock s WHERE s.product_id = p.id) AS stock
             FROM products p WHERE p.shop_slug IS NOT NULL ORDER BY p.sort_order, p.id'
        );
    } catch (Throwable $ex) {
        error_log('parent account: shop products: ' . $ex->getMessage());
        return [];
    }
    $bySlug = [];
    foreach ($rows as $r) {
        $bySlug[(string) $r['shop_slug']] = $r;
    }
    $out = [];
    foreach ($rows as $r) {
        $slug = (string) $r['shop_slug'];
        if (!(int) $r['active'] || !isset($shop[$slug])) {
            continue;
        }
        $p = $shop[$slug];
        $parts = (array) ($p['bundle'] ?? []);
        $prices = [];
        if ($parts) {
            // A bundle comes off the shop if any item in it is off sale (same rule as the shop)
            $off = false;
            $sum = 0.0;
            foreach ($parts as $part) {
                if (!isset($bySlug[$part]) || !(int) $bySlug[$part]['active']) {
                    $off = true;
                    break;
                }
                $sum += (float) ($bySlug[$part]['price'] !== null ? $bySlug[$part]['price'] : $bySlug[$part]['youth_price']);
            }
            if ($off) {
                continue;
            }
            if ($r['price'] !== null) {
                $prices = [(float) $r['price']];                       // fixed bundle price (e.g. stocking filler)
            } else {
                $prices = [$sum];
                if ($r['youth_price'] !== null) {
                    $prices[] = (float) $r['youth_price'];              // kids' bundle price (full kit)
                }
            }
            $soldOut = false;
        } else {
            foreach ([$r['price'], $r['youth_price']] as $v) {
                if ($v !== null) {
                    $prices[] = (float) $v;
                }
            }
            $soldOut = (int) $r['stock'] <= 0;
        }
        if (!$prices) {
            continue; // no price yet: not on sale
        }
        $img = '';
        foreach ((array) ($p['images'] ?? []) as $file) {
            if (is_file(pa_shop_dir() . '/images/' . $slug . '/' . $file)) {
                $img = '/shop/images/' . rawurlencode($slug) . '/' . rawurlencode((string) $file);
                break;
            }
        }
        $min = min($prices);
        $out[] = [
            'slug' => $slug,
            'name' => preg_replace('/^Catalan\s+/i', '', (string) $p['name']),
            'img' => $img,
            'price' => (count(array_unique(array_map('strval', $prices))) > 1 ? 'From ' : '') . '£' . number_format($min, 2),
            'sold_out' => $soldOut,
            'url' => '/shop/product.php?slug=' . rawurlencode($slug),
        ];
    }
    return $out;
}

/** Mega Cards: open or not, the price and three designs to show. Same defaults as Ops Mega Cards' own settings. */
function pa_shop_mega(): ?array
{
    try {
        $s = ['shop_open' => '1', 'deadline_date' => '2026-12-11', 'price_pence' => '2500'];
        foreach (pa_all("SELECT setting_key, setting_value FROM mega_card_settings WHERE setting_key IN ('shop_open', 'deadline_date', 'price_pence')") as $r) {
            $s[$r['setting_key']] = (string) $r['setting_value'];
        }
        $open = $s['shop_open'] === '1' && ($s['deadline_date'] === '' || date('Y-m-d') <= $s['deadline_date']);
        $cards = pa_all(
            "SELECT name, image FROM mega_cards WHERE is_active = 1 AND image IS NOT NULL AND image <> '' AND name <> ''
             ORDER BY is_featured DESC, sort_order, id LIMIT 3"
        );
        $count = (int) pa_val("SELECT COUNT(*) FROM mega_cards WHERE is_active = 1 AND image IS NOT NULL AND image <> '' AND name <> ''");
    } catch (Throwable $ex) {
        error_log('parent account: Mega Cards: ' . $ex->getMessage());
        return null;
    }
    if (!$count) {
        return null;
    }
    $imgs = [];
    foreach ($cards as $c) {
        $imgs[] = ['src' => '/megacards/cards/' . rawurlencode((string) $c['image']), 'name' => (string) $c['name']];
    }
    $pence = max(100, (int) $s['price_pence']);
    return ['open' => $open, 'price' => '£' . ($pence % 100 ? number_format($pence / 100, 2) : (string) ($pence / 100)), 'cards' => $imgs, 'count' => $count];
}

/** The family's kit and Mega Cards orders that are still to come or recently collected. */
function pa_shop_orders(int $familyId): array
{
    $out = [];
    try {
        $rows = pa_all(
            "SELECT k.id, k.size, k.quantity, k.status, k.bundle, k.created_at, k.collected_at, p.name AS product, c.first_name
             FROM kit_orders k JOIN products p ON p.id = k.product_id LEFT JOIN children c ON c.id = k.child_id
             WHERE k.family_id = ? AND k.status <> 'cancelled' AND k.created_at > NOW() - INTERVAL 6 MONTH
               AND (k.status <> 'collected' OR k.collected_at IS NULL OR k.collected_at > NOW() - INTERVAL 30 DAY)
             ORDER BY k.id DESC LIMIT 30",
            [$familyId]
        );
        $labels = ['ordered' => ['Ordered', 'todo'], 'ready' => ['Ready to collect', 'ready'], 'collected' => ['Collected', 'done']];
        foreach ($rows as $r) {
            $st = isset($labels[$r['status']]) ? $labels[$r['status']] : ['Ordered', 'todo'];
            $what = preg_replace('/^Catalan\s+/i', '', (string) $r['product']) . ($r['size'] !== '' ? ' · ' . $r['size'] : '') . ((int) $r['quantity'] > 1 ? ' ×' . (int) $r['quantity'] : '');
            $out[] = ['kind' => 'kit', 'what' => $what, 'who' => (string) $r['first_name'], 'status' => $st[0], 'state' => $st[1],
                'when' => (string) $r['created_at'], 'note' => $r['bundle'] ? preg_replace('/^Catalan\s+/i', '', (string) $r['bundle']) : ''];
        }
    } catch (Throwable $ex) {
        error_log('parent account: kit orders: ' . $ex->getMessage());
    }
    try {
        $fam = pa_one('SELECT email, email2 FROM families WHERE id = ?', [$familyId]);
        $emails = [];
        foreach ([(string) ($fam['email'] ?? ''), (string) ($fam['email2'] ?? '')] as $e) {
            $e = strtolower(trim($e));
            if ($e !== '' && !in_array($e, $emails, true)) {
                $emails[] = $e;
            }
        }
        // Orders from the signed-in shop are linked to the family (18 Dec 2026); older ones are found by email
        $refs = [];
        try {
            $refs = array_column(pa_all("SELECT ref FROM shop_order_families WHERE source = 'mega' AND family_id = ?", [$familyId]), 'ref');
        } catch (Throwable $ex) {
            // table not made yet: email only
        }
        $or = [];
        $params = [];
        if ($emails) {
            $or[] = 'LOWER(TRIM(email)) IN (' . implode(',', array_fill(0, count($emails), '?')) . ')';
            $params = $emails;
        }
        if ($refs) {
            $or[] = 'ref IN (' . implode(',', array_fill(0, count($refs), '?')) . ')';
            $params = array_merge($params, $refs);
        }
        $rows = !$or ? [] : pa_all(
            "SELECT ref, child_name, card_count, status, created_at FROM mega_card_orders
             WHERE status IN ('paid', 'printed', 'collected') AND (" . implode(' OR ', $or) . ")
               AND (status <> 'collected' OR collected_at IS NULL OR collected_at > NOW() - INTERVAL 30 DAY)
             ORDER BY id DESC LIMIT 10",
            $params
        );
        $labels = ['paid' => ['Going to print', 'todo'], 'printed' => ['Ready to collect', 'ready'], 'collected' => ['Collected', 'done']];
        foreach ($rows as $r) {
            $n = (int) $r['card_count'];
            $out[] = ['kind' => 'mega', 'what' => 'Mega Card' . ($n === 1 ? '' : 's ×' . $n), 'who' => (string) strtok(trim((string) $r['child_name']), ' '),
                'status' => $labels[$r['status']][0], 'state' => $labels[$r['status']][1], 'when' => (string) $r['created_at'], 'note' => 'Order ' . $r['ref']];
        }
    } catch (Throwable $ex) {
        error_log('parent account: Mega Cards orders: ' . $ex->getMessage());
    }
    // Ready to collect first, then still to come, then collected; newest first within each
    $rank = ['ready' => 0, 'todo' => 1, 'done' => 2];
    usort($out, function ($a, $b) use ($rank) {
        return $rank[$a['state']] !== $rank[$b['state']] ? $rank[$a['state']] - $rank[$b['state']] : strcmp($b['when'], $a['when']);
    });
    return $out;
}

/** GET /shop */
function pa_page_shop(): void
{
    $family = pa_require_family();
    $kids = pa_kids((int) $family['id']);
    pa_render('shop', [
        'title' => 'Shop', 'tab' => 'shop',
        'kit' => pa_shop_kit(),
        'mega' => pa_shop_mega(),
        'orders' => pa_shop_orders((int) $family['id']),
        'kidName' => count($kids) === 1 ? (string) $kids[0]['first_name'] : '',
    ]);
}
