<?php
declare(strict_types=1);

/** 23 Dec 2026 (Matt): only logins with everything (customer money and staff pay: Ben, Matt, Shelley) can add logins,
 *  switch them on or off, reset passwords or change anyone's access. Other admins see the list. */
function users_require_full(): void
{
    Auth::requireAdmin();
    if (!Auth::isFull()) {
        flash('Only Ben, Matt or Shelley can change logins and access.', 'bad');
        redirect('/admin/users');
    }
}

const USER_ACCESS = [
    'finance_access' => ['Customer money', 'Invoices, payments, Direct Debits, Stripe, revenue and sales figures, money reports'],
    'staff_pay_access' => ['Staff pay', 'What each person is paid: rates, wage bill, camp and 1-1 coach pay, extra payments, pay details'],
    'coach_invoice_access' => ['Coach invoices', 'The coach invoice check under Staffing, on its own (for whoever runs the rota)'],
    'daily_only' => ['Day-to-day only', 'No reports, overviews, invoice lists or Admin; their own sales; a family\'s own invoices still show'],
];

/** POST /admin/users/{id}/access: switch one access on or off. */
function users_access(int $id): void
{
    users_require_full();
    Auth::accessColumns();
    $field = (string) input('field', '');
    if (!isset(USER_ACCESS[$field])) {
        redirect('/admin/users');
    }
    $u = Db::one('SELECT * FROM users WHERE id = ?', [$id]) ?? not_found();
    $on = input('on') === '1' ? 1 : 0;
    if ($id === Auth::id() && in_array($field, ['finance_access', 'staff_pay_access', 'daily_only'], true)) {
        flash('You can\'t change your own access. Ask Ben, Matt or Shelley.', 'bad');
        redirect('/admin/users');
    }
    Db::run("UPDATE users SET $field = ? WHERE id = ?", [$on, $id]);
    audit('access_' . $field . ($on ? '_on' : '_off'), 'user', $id);
    flash($u['name'] . ': ' . USER_ACCESS[$field][0] . ($on ? ' on.' : ' off.'));
    redirect('/admin/users');
}

function users_index(): void
{
    Auth::requireAdmin();
    Auth::accessColumns();
    $users = Db::all('SELECT id, name, email, role, active, finance_access, staff_pay_access, coach_invoice_access, daily_only, last_login_at FROM users ORDER BY active DESC, name');
    render('users/index', ['users' => $users, 'title' => 'Staff logins', 'errors' => []]);
}

/** An admin creates a login; the new person sets their own password via a one-time link. */
function users_create(): void
{
    users_require_full();
    $name = (string) input('name', '');
    $email = strtolower((string) input('email', ''));
    $role = (string) input('role', 'staff');
    $errors = [];
    if ($name === '') {
        $errors[] = 'Enter a name.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email.';
    } elseif (Db::value('SELECT id FROM users WHERE email = ?', [$email])) {
        $errors[] = 'Someone already has that email.';
    }
    if (!in_array($role, ['admin', 'staff', 'coach'], true)) {
        $errors[] = 'Pick a role.';
    }
    $password = (string) ($_POST['password'] ?? '');
    if ($p = Auth::passwordProblem($password)) {
        $errors[] = 'Temporary password: ' . $p;
    }
    if ($errors) {
        $users = Db::all('SELECT id, name, email, role, active, finance_access, staff_pay_access, coach_invoice_access, daily_only, last_login_at FROM users ORDER BY active DESC, name');
        render('users/index', ['users' => $users, 'title' => 'Staff logins', 'errors' => $errors]);
        return;
    }
    $id = Db::insert('users', [
        'name' => $name,
        'email' => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role' => $role,
    ]);
    audit('user_created', 'user', $id, ['role' => $role]);
    flash("Login created for $name. Give them the temporary password in person and ask them to change it under My account.");
    redirect('/admin/users');
}

function users_toggle(int $id): void
{
    users_require_full();
    if ($id === Auth::id()) {
        flash('You can\'t switch off your own login.', 'bad');
        redirect('/admin/users');
    }
    Db::run('UPDATE users SET active = 1 - active WHERE id = ?', [$id]);
    audit('user_toggled', 'user', $id);
    redirect('/admin/users');
}

/** Switch full financial access on or off for a login. */
function users_toggle_finance(int $id): void
{
    users_require_full(); // 23 Dec 2026: only full logins (Ben, Matt, Shelley) change access
    $u = Db::one('SELECT id, name, finance_access FROM users WHERE id = ?', [$id]) ?? not_found();
    $on = input('on') === '1' ? 1 : 0;
    if ($id === Auth::id() && !$on) {
        flash('You can\'t remove your own finance access. Ask another person with access to do it.', 'bad');
        redirect('/admin/users');
    }
    Db::run('UPDATE users SET finance_access = ? WHERE id = ?', [$on, $id]);
    audit($on ? 'finance_access_on' : 'finance_access_off', 'user', $id);
    flash($u['name'] . ($on ? ' can now see full financial figures.' : ' can no longer see full financial figures.'));
    redirect('/admin/users');
}

function import_page(): void
{
    Auth::requireAdmin();
    $legacy = config('legacy_db.name');
    $state = Db::all('SELECT * FROM import_state');
    $byStep = array_column($state, null, 'step');
    $counts = [];
    if ($legacy) {
        try {
            $counts = LegacyImporter::sourceCounts();
        } catch (Throwable $ex) {
            $counts = ['error' => $ex->getMessage()];
        }
    }
    render('admin/import', ['title' => 'Import from old CRM', 'legacy' => $legacy, 'byStep' => $byStep, 'counts' => $counts, 'steps' => LegacyImporter::STEPS]);
}

/** Runs one batch of the import, then the page reloads to run the next. Safe to repeat. */
function import_step(): void
{
    Auth::requireAdmin();
    if (function_exists('cs_import_locked') && cs_import_locked()) {
        header('Content-Type: application/json');
        echo json_encode(['error' => '6B imports are locked (Admin → CS numbers).']);
        return;
    }
    if (input('reset') === '1') {
        Db::run('DELETE FROM import_state');
        flash('Import progress reset. Records already imported are updated, not duplicated.');
        redirect('/admin/import');
    }
    @set_time_limit(60);
    $result = LegacyImporter::runBatch(20);
    header('Content-Type: application/json');
    echo json_encode($result);
}

function csv_import_page(): void
{
    Auth::requireAdmin();
    render('admin/import_csv', ['title' => 'Import a CRM export', 'result' => null, 'error' => null]);
}

function csv_import_upload(): void
{
    Auth::requireAdmin();
    if (function_exists('cs_import_locked') && cs_import_locked()) {
        render('admin/import_csv', ['title' => 'Import a CRM export', 'result' => null, 'error' => '6B imports are locked because Ops now runs on its own. Unlock them on Admin → CS numbers if you really need to.']);
        return;
    }
    @set_time_limit(120);
    $f = $_FILES['csv'] ?? null;
    $result = null;
    $error = null;
    if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        $error = 'The upload didn\'t arrive. Try again (the file must be under ' . ini_get('upload_max_filesize') . ').';
    } else {
        try {
            $result = CsvImporter::import($f['tmp_name']);
        } catch (Throwable $ex) {
            error_log((string) $ex);
            $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'Import failed; the error has been logged.';
        } finally {
            @unlink($f['tmp_name']);
        }
    }
    render('admin/import_csv', ['title' => 'Import a CRM export', 'result' => $result, 'error' => $error]);
}


/** POST /admin/users/{id}/password — an admin sets a new temporary password (they tell the person in person). */
function users_reset_password(int $id): void
{
    users_require_full();
    $u = Db::one('SELECT id, name FROM users WHERE id = ?', [$id]) ?? not_found();
    $password = (string) ($_POST['password'] ?? '');
    if ($p = Auth::passwordProblem($password)) {
        flash('New password for ' . $u['name'] . ': ' . $p, 'bad');
        redirect('/admin/users');
    }
    Db::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $id]);
    audit('user_password_reset', 'user', $id);
    flash('New password set for ' . $u['name'] . '. Tell them in person and ask them to change it under My account.');
    redirect('/admin/users');
}
