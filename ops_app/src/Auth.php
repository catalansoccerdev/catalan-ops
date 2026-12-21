<?php
declare(strict_types=1);

final class Auth
{
    private static ?array $user = null;

    public static function startSession(): void
    {
        $secure = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        // Sessions live in Ops' own folder (30 Oct 2026): cPanel clears its shared session folder after 24 minutes
        // idle, which was logging people out. Stay signed in for 12 hours without activity.
        $life = 43200;
        $dir = dirname(__DIR__) . '/storage/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '200');
        }
        session_name('ops_session');
        session_set_cookie_params([
            'lifetime' => $life,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) $life);
        session_start();

        // Log out after 12 hours of inactivity
        if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > $life) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['last_seen'] = time();
        // Keep the cookie's expiry rolling forward while they're using Ops
        if (!headers_sent()) {
            setcookie(session_name(), session_id(), ['expires' => time() + $life, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
        }
    }

    public static function user(): ?array
    {
        if (self::$user === null && !empty($_SESSION['user_id'])) {
            self::$user = Db::one('SELECT id, name, email, role, finance_access, staff_pay_access FROM users WHERE id = ? AND active = 1', [$_SESSION['user_id']]);
            if (!self::$user) {
                unset($_SESSION['user_id']);
            }
        }
        return self::$user;
    }

    public static function id(): ?int
    {
        return isset(self::user()['id']) ? (int) self::user()['id'] : null;
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'admin';
    }

    /** Full financial figures (Direct Debit totals, paid invoices) — only for people switched on in Staff logins. */
    public static function canSeeFinance(): bool
    {
        return (int) (self::user()['finance_access'] ?? 0) === 1;
    }

    /** Staff pay (5 Nov 2026): coach rates, the wage bill and the coach invoice check. Full finance includes it;
     *  staff_pay_access gives it on its own (e.g. Ollie, who does coach invoicing and resourcing). */
    public static function canSeeStaffPay(): bool
    {
        return self::canSeeFinance() || (int) (self::user()['staff_pay_access'] ?? 0) === 1;
    }

    public static function require(): void
    {
        if (!self::user()) {
            redirect('/login');
        }
    }

    public static function requireAdmin(): void
    {
        self::require();
        if (!self::isAdmin()) {
            http_response_code(403);
            exit('Only admins can do that.');
        }
    }

    /** Returns null on success, or an error message. */
    public static function attempt(string $email, string $password): ?string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $recent = (int) Db::value(
            'SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE',
            [$ip]
        );
        if ($recent >= 8) {
            return 'Too many attempts. Please wait 15 minutes and try again.';
        }

        $user = Db::one('SELECT id, password_hash FROM users WHERE email = ? AND active = 1', [$email]);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            Db::insert('login_attempts', ['ip' => $ip, 'email' => mb_substr($email, 0, 190)]);
            return 'That email and password don\'t match.';
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            Db::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        Db::run('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
        Db::run('DELETE FROM login_attempts WHERE ip = ?', [$ip]);
        self::$user = null;
        audit('login');
        return null;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        self::$user = null;
    }

    public static function passwordProblem(string $password): ?string
    {
        if (mb_strlen($password) < 12) {
            return 'Use at least 12 characters.';
        }
        return null;
    }
}
