<?php
declare(strict_types=1);

// Ops > Mega Cards admin (ops.catalansoccer.com/megacards). Only the logins listed in config can use it.
$lib = getenv('MC_LIB') ?: '/home/catalans/ops_app/megacards/lib';
require $lib . '/bootstrap.php';

mc_admin_boot();
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');

$user = mc_current_user();
if (!$user) {
    mc_redirect(mc_ops_login_url());
}
if (!mc_user_allowed($user)) {
    http_response_code(403);
    echo mc_view('admin/denied', ['user' => $user]);
    exit;
}

$db = mc_pdo();
mc_seed_if_empty($db);
$p = mc_get('p', 'orders');
$finance = !empty($user['finance']);

/* Card photos, served from here so they show inside Ops whatever its content rules. */
if ($p === 'img') {
    $f = mc_get('f');
    $path = mc_cards_dir() . '/' . $f;
    if (!mc_valid_image_name($f) || !is_file($path)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, max-age=86400');
    readfile($path);
    exit;
}

if ($p === 'csv') {
    if (mc_get('list') === 'unfinished') {
        mc_unfinished_csv($db);
    } else {
        mc_csv($db);
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require MC_ROOT . '/lib/admin_actions.php';
    mc_admin_handle($db, $user);
}

$settings = mc_settings($db);
$common = ['user' => $user, 'finance' => $finance, 'settings' => $settings, 'page' => $p, 'stripeMode' => mc_stripe_mode()];

switch ($p) {
    case 'order':
        $order = mc_order($db, (int)mc_get('id'));
        if (!$order) {
            mc_flash('That order was not found.', 'err');
            mc_redirect('?p=orders');
        }
        $content = mc_view('admin/order', $common + ['order' => $order]);
        $title = 'Order ' . $order['ref'];
        break;
    case 'print':
        $content = mc_view('admin/print', $common + ['run' => mc_print_run($db)]);
        $title = 'Print run';
        break;
    case 'handout':
        $content = mc_view('admin/handout', $common + ['groups' => mc_handout($db)]);
        $title = 'Hand-out list';
        break;
    case 'cards':
        $content = mc_view('admin/cards', $common + ['sections' => mc_sections($db), 'cards' => mc_cards($db)]);
        $title = 'Cards';
        break;
    case 'settings':
        $content = mc_view('admin/settings', $common + ['open' => mc_shop_open($settings)]);
        $title = 'Settings';
        break;
    case 'unfinished':
        $rows = mc_unfinished($db);
        $content = mc_view('admin/unfinished', $common + ['rows' => $rows, 'stats' => mc_unfinished_stats($rows), 'open' => mc_shop_open($settings)]);
        $title = 'Unfinished checkouts';
        break;
    default:
        $p = 'orders';
        $common['page'] = 'orders';
        $status = mc_get('status');
        $q = mc_get('q');
        $content = mc_view('admin/orders', $common + [
            'orders' => mc_orders($db, $status, $q),
            'counts' => mc_status_counts($db),
            'stats' => mc_stats($db),
            'status' => $status,
            'q' => $q,
            'open' => mc_shop_open($settings),
            'unfinished' => count(mc_unfinished($db)),
        ]);
        $title = 'Orders';
}

echo mc_view('admin/layout', $common + ['title' => $title, 'content' => $content, 'flash' => mc_flash()]);
