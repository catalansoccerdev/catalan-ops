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
            $sql = 'SELECT id, name, email, role, finance_access, staff_pay_access, coach_invoice_access, daily_only FROM users WHERE id = ? AND active = 1';
            try {
                self::$user = Db::one($sql, [$_SESSION['user_id']]);
            } catch (Throwable $e) {
                self::accessColumns(); // first request after the 23 Dec 2026 roles change
                self::$user = Db::one($sql, [$_SESSION['user_id']]);
            }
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

    /** Staff pay: coach rates, the wage bill, camp and 1-1 coach pay, extra payments and pay details.
     *  23 Dec 2026 (Matt): its own switch, no longer part of finance, so managers can see customer money without
     *  seeing what each person is paid. Ben, Matt and Shelley have it. */
    public static function canSeeStaffPay(): bool
    {
        return (int) (self::user()['staff_pay_access'] ?? 0) === 1;
    }

    /** The coach invoice check (Staffing → Coach invoices): staff pay, or just this page (Ollie2, who runs the rota). */
    public static function canSeeCoachInvoices(): bool
    {
        return self::canSeeStaffPay() || (int) (self::user()['coach_invoice_access'] ?? 0) === 1;
    }

    /** Everything: customer money and staff pay. Only these logins can change anyone's access or manage logins. */
    public static function isFull(): bool
    {
        return self::canSeeFinance() && self::canSeeStaffPay();
    }

    /** Day-to-day only (Maki): no reports, overviews, invoice lists or Admin; their own sales; a family's own invoices. */
    public static function isDaily(): bool
    {
        return (int) (self::user()['daily_only'] ?? 0) === 1;
    }

    /** Adds the access columns, and the first time applies Matt's 23 Dec 2026 roles (matched by id and name). */
    public static function accessColumns(): void
    {
        $cols = array_column(Db::all('SHOW COLUMNS FROM users'), 'Field');
        $new = !in_array('daily_only', $cols, true);
        if (!in_array('coach_invoice_access', $cols, true)) {
            Db::run('ALTER TABLE users ADD COLUMN coach_invoice_access TINYINT(1) NOT NULL DEFAULT 0');
        }
        if ($new) {
            Db::run('ALTER TABLE users ADD COLUMN daily_only TINYINT(1) NOT NULL DEFAULT 0');
            // [id, first name, finance, staff pay, coach invoices, daily only]
            foreach ([[1, 'Ben', 1, 1, 0, 0], [5, 'Matt', 1, 1, 0, 0], [7, 'Shelley', 1, 1, 0, 0], [2, 'Olly', 1, 0, 0, 0],
                         [3, 'Ollie', 1, 0, 1, 0], [4, 'Maki', 0, 0, 0, 1]] as [$id, $name, $fin, $pay, $inv, $daily]) {
                Db::run('UPDATE users SET finance_access = ?, staff_pay_access = ?, coach_invoice_access = ?, daily_only = ? WHERE id = ? AND name LIKE ?',
                    [$fin, $pay, $inv, $daily, $id, $name . '%']);
            }
            try {
                Db::insert('audit_log', ['user_id' => null, 'action' => 'access_roles_20261223', 'entity' => 'user', 'entity_id' => null, 'details' => '{}']);
            } catch (Throwable $e) {
            }
        }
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
