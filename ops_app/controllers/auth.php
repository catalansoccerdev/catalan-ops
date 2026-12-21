<?php
declare(strict_types=1);

function login_form(): void
{
    if (Auth::user()) {
        redirect('/');
    }
    render('auth/login', ['title' => 'Sign in', 'error' => null, 'email' => ''], 'layout/plain');
}

function login_submit(): void
{
    $email = strtolower((string) input('email', ''));
    $error = Auth::attempt($email, (string) ($_POST['password'] ?? ''));
    if ($error) {
        render('auth/login', ['title' => 'Sign in', 'error' => $error, 'email' => $email], 'layout/plain');
        return;
    }
    redirect('/');
}

function logout(): void
{
    Auth::logout();
    redirect('/login');
}

function users_exist(): bool
{
    try {
        return (int) Db::value('SELECT COUNT(*) FROM users') > 0;
    } catch (PDOException) {
        return false; // tables not created yet
    }
}

/**
 * First run: needs ?token= matching config setup_token. Creates tables and the first admin.
 * Later: an admin can use it to apply new database updates after an upgrade.
 */
function setup_form(): void
{
    if (users_exist()) {
        Auth::requireAdmin();
        render('auth/setup_upgrade', ['title' => 'Database updates', 'pending' => array_map('basename', Migrator::pending()), 'applied' => []]);
        return;
    }
    $token = (string) input('token', '');
    if (!setup_token_ok($token)) {
        http_response_code(403);
        exit('Setup is locked. Open the setup link that includes the setup code from config.php.');
    }
    render('auth/setup', ['title' => 'Set up Ops', 'token' => $token, 'errors' => [], 'old' => []], 'layout/plain');
}

function setup_submit(): void
{
    if (users_exist()) {
        Auth::requireAdmin();
        $applied = Migrator::run();
        audit('migrate', null, null, ['applied' => $applied]);
        render('auth/setup_upgrade', ['title' => 'Database updates', 'pending' => [], 'applied' => $applied]);
        return;
    }
    $token = (string) input('token', '');
    if (!setup_token_ok($token)) {
        http_response_code(403);
        exit('Setup is locked.');
    }
    $old = ['name' => (string) input('name', ''), 'email' => strtolower((string) input('email', ''))];
    $password = (string) ($_POST['password'] ?? '');
    $errors = [];
    if ($old['name'] === '') {
        $errors[] = 'Enter your name.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if ($p = Auth::passwordProblem($password)) {
        $errors[] = $p;
    }
    if ($password !== ($_POST['password_confirm'] ?? '')) {
        $errors[] = 'The two passwords don\'t match.';
    }
    if ($errors) {
        render('auth/setup', ['title' => 'Set up Ops', 'token' => $token, 'errors' => $errors, 'old' => $old], 'layout/plain');
        return;
    }

    Migrator::run();
    $id = Db::insert('users', [
        'name' => $old['name'],
        'email' => $old['email'],
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role' => 'admin',
    ]);
    session_regenerate_id(true);
    $_SESSION['user_id'] = $id;
    audit('setup_complete', 'user', $id);
    flash('Ops is set up. Now remove the setup_token from config.php.');
    redirect('/');
}

function setup_token_ok(string $token): bool
{
    $expected = (string) config('setup_token', '');
    return strlen($expected) >= 20 && hash_equals($expected, $token);
}

function account_form(): void
{
    Auth::require();
    render('auth/account', ['title' => 'My account', 'errors' => []]);
}

function account_save(): void
{
    Auth::require();
    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['password'] ?? '');
    $errors = [];
    $hash = (string) Db::value('SELECT password_hash FROM users WHERE id = ?', [Auth::id()]);
    if (!password_verify($current, $hash)) {
        $errors[] = 'Your current password is wrong.';
    }
    if ($p = Auth::passwordProblem($new)) {
        $errors[] = $p;
    }
    if ($new !== ($_POST['password_confirm'] ?? '')) {
        $errors[] = 'The two new passwords don\'t match.';
    }
    if ($errors) {
        render('auth/account', ['title' => 'My account', 'errors' => $errors]);
        return;
    }
    Db::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), Auth::id()]);
    session_regenerate_id(true);
    audit('password_changed', 'user', Auth::id());
    flash('Password changed.');
    redirect('/account');
}
