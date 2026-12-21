<?php
// Ops menu link to Mega Cards. Included from Ops's layout (views/layout/app.php); shows only for
// the logins listed in megacards/config.php (admin_users).
$mcMenuCfg = require __DIR__ . '/config.php';
$mcMenuMe = class_exists('Auth') ? (Auth::user() ?? []) : [];
$mcMenuAllowed = array_map('strtolower', (array)($mcMenuCfg['admin_users'] ?? []));
if (in_array(strtolower(trim((string)($mcMenuMe['email'] ?? ''))), $mcMenuAllowed, true)) {
    echo '<a href="/megacards/index.php">Mega Cards</a>';
}
unset($mcMenuCfg, $mcMenuMe, $mcMenuAllowed);
