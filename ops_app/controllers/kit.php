<?php
declare(strict_types=1);

/*
 * Kit and merchandise: products with stock per size, and orders for families.
 * An order comes out of stock when it's marked "Ready to collect" (or collected),
 * and goes back into stock if it's cancelled or moved back to "Ordered".
 */

/** Every product/size pair for the order dropdown, with stock. */
function kit_item_options(bool $activeOnly = true): array
{
    return Db::all(
        'SELECT p.id, p.name, p.price, p.youth_price, p.category, COALESCE(s.size, \'\') AS size, COALESCE(s.quantity, 0) AS stock
         FROM products p LEFT JOIN product_stock s ON s.product_id = p.id
         ' . ($activeOnly ? 'WHERE p.active = 1 AND p.is_bundle = 0' : 'WHERE p.is_bundle = 0') . '
         ORDER BY p.sort_order, p.category, p.name, FIELD(s.size, \'YXS\',\'YS\',\'YS/YM\',\'YM\',\'YM/YL\',\'YL\',\'YXL\',\'3XS\',\'2XS\',\'XXS\',\'XS\',\'XS/S\',\'S\',\'M\',\'M/L\',\'L\',\'XL\',\'XL/2XL\',\'XXL\',\'2XL\',\'3XL\'), s.size'
    );
}

function kit_orders_for_family(int $familyId): array
{
    return Db::all(
        'SELECT o.*, p.name AS product, c.first_name FROM kit_orders o JOIN products p ON p.id = o.product_id
         LEFT JOIN children c ON c.id = o.child_id WHERE o.family_id = ? ORDER BY o.created_at DESC LIMIT 30',
        [$familyId]
    );
}

/** GET /kit — orders, open ones first. */
function kit_index(): void
{
    Auth::require();
    kitshop_process(); // file any new online shop orders first
    $status = (string) input('status', 'open');
    $where = match ($status) {
        'all' => '1=1',
        'open' => "o.status IN ('ordered','ready')",
        default => isset(KIT_STATUSES[$status]) ? 'o.status = ' . Db::pdo()->quote($status) : "o.status IN ('ordered','ready')",
    };
    $orders = Db::all(
        "SELECT o.*, p.name AS product, f.name AS family, f.phone, c.first_name, c.last_name,
            COALESCE(s.quantity, 0) AS stock
         FROM kit_orders o JOIN products p ON p.id = o.product_id
         LEFT JOIN families f ON f.id = o.family_id LEFT JOIN children c ON c.id = o.child_id
         LEFT JOIN product_stock s ON s.product_id = o.product_id AND s.size = o.size
         WHERE $where ORDER BY FIELD(o.status, 'ready', 'ordered', 'collected', 'cancelled'), o.created_at DESC LIMIT 500"
    );
    $counts = [];
    foreach (Db::all('SELECT status, COUNT(*) AS n FROM kit_orders GROUP BY status') as $r) {
        $counts[$r['status']] = (int) $r['n'];
    }
    render('kit/index', compact('orders', 'counts', 'status') + ['title' => 'Kit orders']);
}

/** POST /families/{id}/kit — order kit for a family (optionally raising an invoice). */
function kit_order_create(int $familyId): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$familyId]) ?? not_found();
    [$pid, $size] = array_pad(explode(':', (string) input('item', ''), 2), 2, '');
    $product = Db::one('SELECT * FROM products WHERE id = ?', [(int) $pid]);
    if ($product && (int) ($product['is_bundle'] ?? 0) === 1) {
        flash('Bundles are for the website shop: order the items in it one by one here.', 'bad');
        redirect("/families/$familyId#kit");
    }
    $qty = max(1, min(50, (int) input('quantity', 1)));
    $childId = (int) input('child_id', 0) ?: null;
    if (!$product) {
        flash('Pick the item to order.', 'bad');
        redirect("/families/$familyId#kit");
    }
    if ($childId && !Db::value('SELECT id FROM children WHERE id = ? AND family_id = ?', [$childId, $familyId])) {
        $childId = null;
    }
    $price = parse_money(input('price', ''));
    if ($price === null) {
        $price = kit_price_for($product, $size); // kids' price for Y sizes
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $invoiceId = null;
        if (input('raise_invoice') === '1' && $price !== null && $price > 0) {
            $invoiceId = invoice_create([
                'family_id' => $familyId, 'programme_id' => null, 'enrolment_id' => null,
                'description' => 'Kit: ' . $product['name'] . ($size !== '' ? ' (' . $size . ')' : '') . ($qty > 1 ? ' × ' . $qty : ''),
                'total' => round($price * $qty, 2), 'method' => null, 'issued_on' => date('Y-m-d'), 'notes' => null,
            ]);
        }
        $orderId = Db::insert('kit_orders', [
            'family_id' => $familyId, 'child_id' => $childId, 'product_id' => $product['id'], 'size' => mb_substr($size, 0, 30),
            'quantity' => $qty, 'price' => $price, 'paid' => input('paid') === '1' ? 1 : 0, 'invoice_id' => $invoiceId,
            'note' => mb_substr((string) input('note', ''), 0, 255) ?: null, 'user_id' => Auth::id(),
        ]);
        if (input('ready_now') === '1') {
            kit_set_status(Db::one('SELECT * FROM kit_orders WHERE id = ?', [$orderId]), 'ready');
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('kit_ordered', 'family', $familyId, ['order_id' => $orderId, 'product' => $product['name'], 'size' => $size, 'qty' => $qty]);
    flash($product['name'] . ($size !== '' ? " ($size)" : '') . ' ordered.' . ($invoiceId ? ' Invoice raised for ' . money($price * $qty) . '.' : ''));
    redirect("/families/$familyId#kit");
}

/** POST /kit/orders/{id}/status */
function kit_order_status(int $id): void
{
    Auth::require();
    $order = Db::one('SELECT * FROM kit_orders WHERE id = ?', [$id]) ?? not_found();
    $to = (string) input('to', '');
    if (!isset(KIT_STATUSES[$to])) {
        flash('Unknown status.', 'bad');
    } else {
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            kit_set_status($order, $to);
            if (input('paid') === '1') {
                Db::run('UPDATE kit_orders SET paid = 1 WHERE id = ?', [$id]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        audit('kit_status', 'family', $order['family_id'] ? (int) $order['family_id'] : null, ['order_id' => $id, 'from' => $order['status'], 'to' => $to]);
        flash('Marked as ' . strtolower(KIT_STATUSES[$to]) . '.');
    }
    $back = (string) input('back', '');
    redirect(preg_match('#^/(kit|families/\d+)#', $back) ? $back : '/kit');
}

/** GET /kit/stock — products and how many of each size are in stock. */
function kit_stock(): void
{
    Auth::require();
    $products = Db::all(
        "SELECT p.*,
            (SELECT COALESCE(SUM(o.quantity), 0) FROM kit_orders o WHERE o.product_id = p.id AND o.status = 'ordered') AS waiting
         FROM products p ORDER BY p.active DESC, p.sort_order, p.category, p.name"
    );
    $stock = [];
    foreach (kit_item_options(false) as $r) {
        $stock[(int) $r['id']][] = $r;
    }
    render('kit/stock', compact('products', 'stock') + ['title' => 'Kit stock']);
}

/** Parse "XS, S, M" into sizes. */
function kit_sizes(string $raw): array
{
    $out = [];
    foreach (preg_split('/[,\n]+/', $raw) as $s) {
        $s = mb_substr(trim($s), 0, 30);
        if ($s !== '') {
            $out[mb_strtoupper($s)] = $s;
        }
    }
    return array_values($out);
}

function kit_product_create(): void
{
    Auth::require();
    $name = mb_substr(trim((string) input('name', '')), 0, 120);
    if ($name === '') {
        flash('Give the product a name.', 'bad');
        redirect('/kit/stock');
    }
    $pid = Db::insert('products', [
        'name' => $name,
        'category' => mb_substr(trim((string) input('category', '')), 0, 60) ?: null,
        'price' => parse_money(input('price', '')),
        'youth_price' => parse_money(input('youth_price', '')),
    ]);
    $sizes = kit_sizes((string) input('sizes', '')) ?: [''];
    foreach ($sizes as $s) {
        Db::run('INSERT IGNORE INTO product_stock (product_id, size, quantity) VALUES (?, ?, 0)', [$pid, $s]);
    }
    audit('product_created', null, null, ['product_id' => $pid, 'name' => $name]);
    flash("$name added. Now enter how many of each size you have.");
    redirect('/kit/stock#p' . $pid);
}

/** POST /kit/products/{id} — edit details, stock counts and sizes. */
function kit_product_update(int $id): void
{
    Auth::require();
    $p = Db::one('SELECT * FROM products WHERE id = ?', [$id]) ?? not_found();
    $name = mb_substr(trim((string) input('name', $p['name'])), 0, 120) ?: $p['name'];
    Db::run('UPDATE products SET name = ?, category = ?, price = ?, youth_price = ?, active = ? WHERE id = ?', [
        $name,
        mb_substr(trim((string) input('category', '')), 0, 60) ?: null,
        parse_money(input('price', '')),
        parse_money(input('youth_price', '')),
        input('active') === '1' ? 1 : 0,
        $id,
    ]);
    $qty = input('qty', []);
    if (is_array($qty)) {
        foreach ($qty as $size => $n) {
            if (is_numeric($n)) {
                Db::run('UPDATE product_stock SET quantity = ? WHERE product_id = ? AND size = ?', [(int) $n, $id, $size === '_one' ? '' : (string) $size]);
            }
        }
    }
    foreach (kit_sizes((string) input('new_sizes', '')) as $s) {
        Db::run('INSERT IGNORE INTO product_stock (product_id, size, quantity) VALUES (?, ?, 0)', [$id, $s]);
    }
    // A product that now has real sizes doesn't need its "one size" row any more, if it's empty.
    Db::run("DELETE FROM product_stock WHERE product_id = ? AND size = '' AND quantity = 0
             AND (SELECT n FROM (SELECT COUNT(*) AS n FROM product_stock WHERE product_id = ? AND size <> '') x) > 0
             AND NOT EXISTS (SELECT 1 FROM kit_orders o WHERE o.product_id = ? AND o.size = '')", [$id, $id, $id]);
    audit('product_updated', null, null, ['product_id' => $id]);
    flash("$name saved.");
    redirect('/kit/stock#p' . $id);
}

/** Price for one item at a size: the kids' price for Y sizes when there is one (17 Nov 2026). */
function kit_price_for(array $p, string $size): ?float
{
    if (strncmp($size, 'Y', 1) === 0 && isset($p['youth_price']) && $p['youth_price'] !== null) {
        return (float) $p['youth_price'];
    }
    return isset($p['price']) && $p['price'] !== null ? (float) $p['price'] : null;
}
