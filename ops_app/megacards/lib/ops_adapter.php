<?php
declare(strict_types=1);

/*
 * The only file that knows about Ops. On deploy these four functions are pointed at Ops's own
 * database connection, session and logged-in user (marked OPS WIRING). Nothing else in the
 * module touches Ops internals.
 */

function mc_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    // On the server: Ops's own connection (Db::pdo), with the settings this module expects.
    if (class_exists('Db') && method_exists('Db', 'pdo')) {
        $pdo = Db::pdo();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $pdo->exec("SET NAMES utf8mb4");
        return $pdo;
    }
    $opsCfg = mc_cfg('ops_config');
    if ($opsCfg && is_file($opsCfg)) {
        // Same database as Ops, read from Ops's own settings file (the shop on PHP 7.4 can't load Ops itself).
        $c = (require $opsCfg)['db'];
        $db = [
            'dsn' => sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $c['host'], $c['name']),
            'user' => $c['user'],
            'pass' => $c['pass'],
        ];
    } else {
        $db = mc_cfg('db');
    }
    $pdo = new PDO($db['dsn'], $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET NAMES utf8mb4");
    return $pdo;
}

function mc_admin_boot(): void
{
    // Start the session exactly as Ops does, so the Ops login carries over to /megacards.
    if (class_exists('Auth') && method_exists('Auth', 'startSession')) {
        Auth::startSession();
        return;
    }
    mc_session_start(mc_cfg('admin_session_name') ?: 'PHPSESSID');
}

/** The logged-in Ops user as ['email' => ..., 'name' => ..., 'finance' => bool], or null. */
function mc_current_user(): ?array
{
    // The logged-in Ops user (Auth::user reads the users table; switched-off logins return null).
    if (class_exists('Auth') && method_exists('Auth', 'user')) {
        $u = Auth::user();
        if (!$u) {
            return null;
        }
        return [
            'email' => (string)($u['email'] ?? ''),
            'name' => (string)($u['name'] ?? ''),
            'finance' => method_exists('Auth', 'canSeeFinance') ? Auth::canSeeFinance() : false,
        ];
    }
    $dev = mc_cfg('dev_user');
    if (is_array($dev)) {
        return $dev;
    }
    return null;
}

function mc_ops_login_url(): string
{
    return (string)(mc_cfg('ops_login_url') ?: '/');
}

function mc_user_allowed(array $user): bool
{
    $allowed = array_map('strtolower', (array)mc_cfg('admin_users'));
    return in_array(strtolower(trim((string)($user['email'] ?? ''))), $allowed, true);
}
