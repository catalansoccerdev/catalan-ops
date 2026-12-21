<?php
// Coach onboarding (24 Nov 2026): new and existing coaches fill in their details, the safeguarding induction,
// the general staff contract and the conduct & standards form inside the coach area (/coach/onboarding).
// Office: /onboarding (list, settings) and /onboarding/{staff id} (review, countersign, ask to redo).
// While the "block" switch is on, a coach signed in with their personal PIN can't use the rest of the coach
// area until all four steps are submitted (onb_gate, called from sesscat_coach_require and coach_me_page).
// Pay details (NI, bank) are stored encrypted (AES-256-GCM, key in storage/onb.key) and only shown to
// logins with staff pay access.
declare(strict_types=1);

function onb_tables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    Db::run("CREATE TABLE IF NOT EXISTS onb_people (
        staff_id INT UNSIGNED NOT NULL PRIMARY KEY,
        required TINYINT(1) NOT NULL DEFAULT 1,
        role VARCHAR(80) NULL, start_date DATE NULL, terms_doc VARCHAR(190) NULL,
        countersign_name VARCHAR(120) NULL, countersign_role VARCHAR(80) NULL,
        countersigned_by INT UNSIGNED NULL, countersigned_at DATETIME NULL,
        updated_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    Db::run("CREATE TABLE IF NOT EXISTS onb_steps (
        staff_id INT UNSIGNED NOT NULL, step VARCHAR(20) NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'submitted',
        data MEDIUMTEXT NULL, signed_name VARCHAR(160) NULL, signed_at DATETIME NULL,
        ip VARCHAR(64) NULL, ua VARCHAR(255) NULL, version VARCHAR(20) NULL,
        reviewed_by INT UNSIGNED NULL, reviewed_at DATETIME NULL, review_note TEXT NULL,
        PRIMARY KEY (staff_id, step)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    Db::run("CREATE TABLE IF NOT EXISTS onb_log (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, staff_id INT UNSIGNED NOT NULL, step VARCHAR(20) NOT NULL,
        action VARCHAR(20) NOT NULL, data MEDIUMTEXT NULL, signed_name VARCHAR(160) NULL,
        user_id INT UNSIGNED NULL, ip VARCHAR(64) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY (staff_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    Db::run("CREATE TABLE IF NOT EXISTS onb_secure (
        staff_id INT UNSIGNED NOT NULL PRIMARY KEY, blob_enc TEXT NOT NULL, updated_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/* ---------- settings ---------- */

function onb_setting_keys(): array
{
    return [
        'onb_sg_lead' => 'Safeguarding lead', 'onb_sg_phone' => 'Safeguarding lead telephone', 'onb_sg_email' => 'Safeguarding lead email',
        'onb_sg_alt' => 'Alternative senior contact', 'onb_sg_alt_phone' => 'Alternative contact telephone', 'onb_sg_alt_email' => 'Alternative contact email',
        'onb_sg_policy' => 'Where the full safeguarding policy is kept',
    ];
}

function onb_contacts(): array
{
    $o = [];
    foreach (array_keys(onb_setting_keys()) as $k) {
        $o[$k] = bk_get($k, '');
    }
    return $o;
}

function onb_contacts_ready(): bool
{
    $c = onb_contacts();
    return $c['onb_sg_lead'] !== '' && $c['onb_sg_phone'] !== '' && $c['onb_sg_alt'] !== '' && $c['onb_sg_alt_phone'] !== '';
}

function onb_enforced(): bool
{
    return bk_get('onb_enforce', '0') === '1';
}

/* ---------- people and steps ---------- */

function onb_person(int $staffId): array
{
    onb_tables();
    $p = Db::one('SELECT * FROM onb_people WHERE staff_id = ?', [$staffId]);
    return $p ?: ['staff_id' => $staffId, 'required' => 1, 'role' => null, 'start_date' => null, 'terms_doc' => null,
        'countersign_name' => null, 'countersign_role' => null, 'countersigned_by' => null, 'countersigned_at' => null];
}

function onb_person_save(int $staffId, array $fields): void
{
    onb_tables();
    $p = onb_person($staffId);
    $row = array_merge($p, $fields, ['staff_id' => $staffId, 'updated_at' => date('Y-m-d H:i:s')]);
    $cols = ['staff_id', 'required', 'role', 'start_date', 'terms_doc', 'countersign_name', 'countersign_role', 'countersigned_by', 'countersigned_at', 'updated_at'];
    $vals = array_map(fn($c) => $row[$c] ?? null, $cols);
    Db::run('REPLACE INTO onb_people (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', $vals);
}

/** step => row (only steps that have been submitted) */
function onb_step_rows(int $staffId): array
{
    onb_tables();
    $o = [];
    foreach (Db::all('SELECT * FROM onb_steps WHERE staff_id = ?', [$staffId]) as $r) {
        $r['d'] = json_decode((string) $r['data'], true) ?: [];
        $o[$r['step']] = $r;
    }
    return $o;
}

function onb_step_done(?array $row): bool
{
    return $row && in_array($row['status'], ['submitted', 'approved'], true);
}

function onb_progress(int $staffId): array
{
    $rows = onb_step_rows($staffId);
    $done = 0;
    foreach (array_keys(onb_steps_def()) as $s) {
        $done += onb_step_done($rows[$s] ?? null) ? 1 : 0;
    }
    return ['rows' => $rows, 'done' => $done, 'total' => count(onb_steps_def()), 'complete' => $done === count(onb_steps_def())];
}

/** Office still has something to do: safeguarding not reviewed, or contract not countersigned. */
function onb_needs_office(int $staffId, ?array $rows = null, ?array $person = null): array
{
    $rows ??= onb_step_rows($staffId);
    $person ??= onb_person($staffId);
    $o = [];
    if (($rows['safeguarding']['status'] ?? '') === 'submitted') {
        $o[] = 'Review safeguarding answers';
    }
    if (onb_step_done($rows['contract'] ?? null) && empty($person['countersigned_at'])) {
        $o[] = 'Countersign contract';
    }
    return $o;
}

function onb_office_count(): int
{
    try {
        onb_tables();
        $sg = (int) Db::value("SELECT COUNT(*) FROM onb_steps s JOIN staff t ON t.id = s.staff_id AND t.active = 1 WHERE s.step = 'safeguarding' AND s.status = 'submitted'");
        $ct = (int) Db::value("SELECT COUNT(*) FROM onb_steps s JOIN staff t ON t.id = s.staff_id AND t.active = 1 LEFT JOIN onb_people p ON p.staff_id = s.staff_id
            WHERE s.step = 'contract' AND s.status IN ('submitted','approved') AND p.countersigned_at IS NULL");
        return $sg + $ct;
    } catch (Throwable) {
        return 0;
    }
}

function onb_save_step(int $staffId, string $step, array $data, string $signedName): void
{
    onb_tables();
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    Db::run('REPLACE INTO onb_steps (staff_id, step, status, data, signed_name, signed_at, ip, ua, version, reviewed_by, reviewed_at, review_note)
        VALUES (?, ?, \'submitted\', ?, ?, NOW(), ?, ?, ?, NULL, NULL, NULL)', [$staffId, $step, $json, $signedName, $ip, $ua, ONB_VERSION]);
    Db::insert('onb_log', ['staff_id' => $staffId, 'step' => $step, 'action' => 'submitted', 'data' => $json, 'signed_name' => $signedName, 'ip' => $ip]);
}

/* ---------- encryption for pay details ---------- */

function onb_key(): string
{
    $f = APP_ROOT . '/storage/onb.key';
    if (!is_file($f)) {
        $k = random_bytes(32);
        if (file_put_contents($f, base64_encode($k), LOCK_EX) === false) {
            throw new RuntimeException('Could not create the onboarding key');
        }
        @chmod($f, 0600);
        return $k;
    }
    $k = base64_decode(trim((string) file_get_contents($f)), true);
    if ($k === false || strlen($k) !== 32) {
        throw new RuntimeException('Onboarding key is damaged');
    }
    return $k;
}

function onb_encrypt(array $data): string
{
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt(json_encode($data), 'aes-256-gcm', onb_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($ct === false) {
        throw new RuntimeException('Encryption failed');
    }
    return 'v1:' . base64_encode($iv . $tag . $ct);
}

function onb_decrypt(string $blob): ?array
{
    if (!str_starts_with($blob, 'v1:')) {
        return null;
    }
    $raw = base64_decode(substr($blob, 3), true);
    if ($raw === false || strlen($raw) < 29) {
        return null;
    }
    $pt = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', onb_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $pt === false ? null : (json_decode($pt, true) ?: null);
}

function onb_pay_get(int $staffId): ?array
{
    onb_tables();
    $b = Db::value('SELECT blob_enc FROM onb_secure WHERE staff_id = ?', [$staffId]);
    return $b ? onb_decrypt((string) $b) : null;
}

function onb_mask(string $v, int $show = 2): string
{
    $v = (string) $v;
    $n = strlen($v);
    return $n <= $show ? $v : str_repeat('•', $n - $show) . substr($v, -$show);
}

function onb_can_see_pay(): bool
{
    return Auth::canSeeStaffPay();
}

/* ---------- gate ---------- */

function onb_required(array $me): bool
{
    return (int) onb_person((int) $me['id'])['required'] === 1;
}

function onb_gate(array $me): void
{
    try {
        if (!onb_enforced() || !onb_required($me) || onb_progress((int) $me['id'])['complete']) {
            return;
        }
    } catch (Throwable) {
        return; // never lock coaches out because of an onboarding error
    }
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if (str_starts_with($path, '/coach/onboarding') || $path === '/coach/me/out' || $path === '/coach/lock') {
        return;
    }
    redirect('/coach/onboarding');
}

/* ---------- coach pages ---------- */

function onb_coach_me(): array
{
    sesscat_coach_require(false);
    $me = function_exists('coach_me') ? coach_me() : null;
    if (!$me) {
        redirect('/coach/me');
    }
    onb_tables();
    return $me;
}

function onb_coach_render(string $step, array $me, array $extra = []): void
{
    $prog = onb_progress((int) $me['id']);
    $blocked = onb_enforced() && onb_required($me) && !$prog['complete'];
    render('onboarding/coach', $extra + [
        'me' => $me, 'step' => $step, 'prog' => $prog, 'person' => onb_person((int) $me['id']),
        'contacts' => onb_contacts(), 'blocked' => $blocked,
        'errors' => $extra['errors'] ?? [], 'old' => $extra['old'] ?? [], 'view' => $extra['view'] ?? false,
        'title' => 'Getting started', 'coachTab' => $blocked ? '' : 'me',
    ], 'layout/coach');
}

function onb_coach_home(): void
{
    $me = onb_coach_me();
    onb_coach_render('', $me);
}

function onb_coach_step(string $step): void
{
    $me = onb_coach_me();
    onb_coach_render($step, $me, ['view' => (string) input('view', '') === '1']);
}

function onb_coach_details(): void { onb_coach_step('details'); }
function onb_coach_safeguarding(): void { onb_coach_step('safeguarding'); }
function onb_coach_contract(): void { onb_coach_step('contract'); }
function onb_coach_conduct(): void { onb_coach_step('conduct'); }

function onb_clean(string $k, int $max = 190): string
{
    return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($_POST[$k] ?? ''))), 0, $max);
}

function onb_next_url(int $staffId): string
{
    $rows = onb_step_rows($staffId);
    foreach (array_keys(onb_steps_def()) as $s) {
        if (!onb_step_done($rows[$s] ?? null)) {
            return '/coach/onboarding/' . $s;
        }
    }
    return '/coach/onboarding';
}

function onb_coach_details_submit(): void
{
    $me = onb_coach_me();
    $id = (int) $me['id'];
    $d = [];
    foreach (['full_name' => 120, 'dob' => 10, 'address' => 300, 'postcode' => 12, 'phone' => 30, 'email' => 190,
        'ec_name' => 120, 'ec_rel' => 60, 'ec_phone' => 30] as $k => $max) {
        $d[$k] = onb_clean($k, $max);
    }
    $d['postcode'] = strtoupper($d['postcode']);
    $pay = [
        'ni' => strtoupper(preg_replace('/\s+/', '', (string) ($_POST['ni'] ?? ''))),
        'acct_name' => onb_clean('acct_name', 120),
        'sort' => preg_replace('/\D+/', '', (string) ($_POST['sort'] ?? '')),
        'acct' => preg_replace('/\D+/', '', (string) ($_POST['acct'] ?? '')),
    ];
    $errors = [];
    foreach (['full_name' => 'your full name', 'dob' => 'your date of birth', 'address' => 'your address', 'postcode' => 'your postcode',
        'phone' => 'your phone number', 'email' => 'your email', 'ec_name' => 'an emergency contact name', 'ec_rel' => 'how they\'re related to you',
        'ec_phone' => 'an emergency contact phone number'] as $k => $label) {
        if ($d[$k] === '') {
            $errors[$k] = 'Enter ' . $label . '.';
        }
    }
    if ($d['dob'] !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['dob']) || $d['dob'] > date('Y-m-d', strtotime('-14 years')) || $d['dob'] < '1930-01-01')) {
        $errors['dob'] = 'Check your date of birth.';
    }
    if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Check your email address.';
    }
    foreach (['phone', 'ec_phone'] as $k) {
        if ($d[$k] !== '' && strlen(preg_replace('/\D+/', '', $d[$k])) < 10) {
            $errors[$k] = 'Check this phone number.';
        }
    }
    if (!preg_match('/^[A-CEGHJ-PR-TW-Z]{2}\d{6}[A-D]$/', $pay['ni'])) {
        $errors['ni'] = 'Enter your National Insurance number, like QQ123456C.';
    }
    if ($pay['acct_name'] === '') {
        $errors['acct_name'] = 'Enter the name on the bank account.';
    }
    if (strlen($pay['sort']) !== 6) {
        $errors['sort'] = 'The sort code should be 6 digits.';
    }
    if (strlen($pay['acct']) !== 8) {
        $errors['acct'] = 'The account number should be 8 digits.';
    }
    if ($errors) {
        onb_coach_render('details', $me, ['errors' => $errors, 'old' => $d + ['acct_name' => $pay['acct_name']]]);
        return;
    }
    Db::run('REPLACE INTO onb_secure (staff_id, blob_enc, updated_at) VALUES (?, ?, NOW())', [$id, onb_encrypt($pay)]);
    onb_save_step($id, 'details', $d, $d['full_name']);
    // Fill gaps on the staff record so the office has their phone and email
    Db::run('UPDATE staff SET phone = COALESCE(NULLIF(phone, \'\'), ?), email = COALESCE(NULLIF(email, \'\'), ?), updated_at = NOW() WHERE id = ?', [$d['phone'], $d['email'], $id]);
    flash('Your details are saved.');
    redirect(onb_next_url($id));
}

function onb_full_name(int $staffId, array $me): string
{
    $rows = onb_step_rows($staffId);
    return (string) ($rows['details']['d']['full_name'] ?? $me['name']);
}

function onb_coach_safeguarding_submit(): void
{
    $me = onb_coach_me();
    $id = (int) $me['id'];
    $answers = [];
    $errors = [];
    $score = 0;
    foreach (onb_sg_quiz() as $n => [$q, $opts, $right]) {
        $a = (string) ($_POST['q' . $n] ?? '');
        if (!isset($opts[$a])) {
            $errors['q' . $n] = 'Choose an answer.';
            continue;
        }
        $answers[$n] = $a;
        $score += $a === $right ? 1 : 0;
    }
    $name = onb_clean('signed_name', 160);
    if (empty($_POST['confirm'])) {
        $errors['confirm'] = 'Tick to confirm you have read and understood the guidance.';
    }
    if (mb_strlen($name) < 3) {
        $errors['signed_name'] = 'Type your full name.';
    }
    if ($errors) {
        onb_coach_render('safeguarding', $me, ['errors' => $errors, 'old' => ['answers' => $answers, 'signed_name' => $name]]);
        return;
    }
    onb_save_step($id, 'safeguarding', ['answers' => $answers, 'score' => $score, 'confirm' => 1], $name);
    flash('Safeguarding induction sent. You scored ' . $score . ' out of 5. A manager will go through your answers with you.');
    redirect(onb_next_url($id));
}

function onb_coach_contract_submit(): void
{
    $me = onb_coach_me();
    $id = (int) $me['id'];
    $name = onb_clean('signed_name', 160);
    $errors = [];
    if (empty($_POST['agree'])) {
        $errors['agree'] = 'Tick to confirm you agree.';
    }
    if (mb_strlen($name) < 3) {
        $errors['signed_name'] = 'Type your full name to sign.';
    }
    if ($errors) {
        onb_coach_render('contract', $me, ['errors' => $errors, 'old' => ['signed_name' => $name]]);
        return;
    }
    $p = onb_person($id);
    $rows = onb_step_rows($id);
    $det = $rows['details']['d'] ?? [];
    onb_save_step($id, 'contract', ['agree' => 1, 'staff_name' => $det['full_name'] ?? $me['name'],
        'address' => trim(($det['address'] ?? '') . ' ' . ($det['postcode'] ?? '')), 'role' => $p['role'], 'start_date' => $p['start_date'], 'terms_doc' => $p['terms_doc']], $name);
    // A new signature needs a fresh countersignature
    onb_person_save($id, ['countersign_name' => null, 'countersign_role' => null, 'countersigned_by' => null, 'countersigned_at' => null]);
    flash('Contract signed. The office will countersign it.');
    redirect(onb_next_url($id));
}

function onb_coach_conduct_submit(): void
{
    $me = onb_coach_me();
    $id = (int) $me['id'];
    $name = onb_clean('signed_name', 160);
    $groups = onb_conduct_groups();
    $ticked = array_map('intval', array_keys((array) ($_POST['g'] ?? [])));
    $all = [];
    foreach (onb_conduct() as $items) {
        $all = array_merge($all, array_keys($items));
    }
    $missing = array_values(array_diff(array_keys($groups), $ticked));
    $errors = [];
    if ($missing) {
        $errors['g'] = 'Tick to confirm you have read each group of standards.';
    }
    if (empty($_POST['confirm'])) {
        $errors['confirm'] = 'Tick to confirm you agree to follow these standards.';
    }
    if (mb_strlen($name) < 3) {
        $errors['signed_name'] = 'Type your full name.';
    }
    if ($errors) {
        onb_coach_render('conduct', $me, ['errors' => $errors, 'old' => ['ticked' => $ticked, 'signed_name' => $name]]);
        return;
    }
    onb_save_step($id, 'conduct', ['groups' => array_keys($groups), 'statements' => $all, 'confirm' => 1], $name);
    $done = onb_progress($id)['complete'];
    flash($done ? 'All done, thank you. You can use the coach area as normal now.' : 'Conduct and standards saved.');
    redirect($done ? '/coach/me' : onb_next_url($id));
}

/* ---------- office pages ---------- */

function onb_office_index(): void
{
    Auth::require();
    onb_tables();
    $staff = Db::all('SELECT id, name, pay_type, coach_pin_hash IS NOT NULL AS has_pin FROM staff WHERE active = 1 ORDER BY name');
    $people = [];
    foreach (Db::all('SELECT * FROM onb_people') as $p) {
        $people[(int) $p['staff_id']] = $p;
    }
    $steps = [];
    foreach (Db::all('SELECT staff_id, step, status, signed_at, data FROM onb_steps') as $r) {
        $steps[(int) $r['staff_id']][$r['step']] = $r;
    }
    $rows = [];
    $stats = ['required' => 0, 'complete' => 0, 'office' => 0];
    foreach ($staff as $s) {
        $sid = (int) $s['id'];
        $p = $people[$sid] ?? onb_person($sid);
        $st = $steps[$sid] ?? [];
        $done = 0;
        foreach (array_keys(onb_steps_def()) as $k) {
            $done += onb_step_done($st[$k] ?? null) ? 1 : 0;
        }
        $office = onb_needs_office($sid, $st, $p);
        $req = (int) $p['required'] === 1;
        if ($req) {
            $stats['required']++;
            $stats['complete'] += $done === 4 ? 1 : 0;
        }
        $stats['office'] += $office ? 1 : 0;
        $rows[] = ['s' => $s, 'p' => $p, 'steps' => $st, 'done' => $done, 'office' => $office, 'required' => $req];
    }
    usort($rows, fn($a, $b) => [(int) !$a['office'], (int) !$a['required'], $a['done'] === 4, $a['s']['name']] <=> [(int) !$b['office'], (int) !$b['required'], $b['done'] === 4, $b['s']['name']]);
    render('onboarding/office_list', ['rows' => $rows, 'stats' => $stats, 'contacts' => onb_contacts(), 'ready' => onb_contacts_ready(),
        'enforced' => onb_enforced(), 'title' => 'Coach onboarding']);
}

function onb_office_settings(): void
{
    Auth::requireAdmin();
    $what = (string) input('what', '');
    if ($what === 'contacts') {
        foreach (array_keys(onb_setting_keys()) as $k) {
            bk_set($k, mb_substr(trim((string) input($k, '')), 0, 190));
        }
        audit('onb_contacts', 'settings', null);
        flash('Safeguarding contacts saved.');
    } elseif ($what === 'enforce') {
        $on = (string) input('on', '0') === '1';
        if ($on && !onb_contacts_ready()) {
            flash('Fill in the safeguarding lead and alternative contact first: coaches see them on the safeguarding form.', 'error');
            redirect('/onboarding');
        }
        bk_set('onb_enforce', $on ? '1' : '0');
        audit($on ? 'onb_enforce_on' : 'onb_enforce_off', 'settings', null);
        flash($on ? 'Switched on. Coaches now have to finish onboarding before using the coach area.' : 'Switched off. Coaches can use the coach area without finishing onboarding.');
    }
    redirect('/onboarding');
}

function onb_staff_or_404(int $id): array
{
    $s = Db::one('SELECT * FROM staff WHERE id = ?', [$id]);
    if (!$s) {
        not_found();
    }
    return $s;
}

function onb_office_show(int $id): void
{
    Auth::require();
    onb_tables();
    $staff = onb_staff_or_404($id);
    $prog = onb_progress($id);
    $person = onb_person($id);
    $pay = null;
    $payShown = false;
    if (onb_can_see_pay()) {
        try {
            $pay = onb_pay_get($id);
        } catch (Throwable $e) {
            $pay = ['error' => $e->getMessage()];
        }
        if ($pay && (string) input('reveal', '') === '1') {
            $payShown = true;
            audit('onb_pay_viewed', 'staff', $id);
        }
    }
    $log = Db::all('SELECT l.*, u.name AS user_name FROM onb_log l LEFT JOIN users u ON u.id = l.user_id WHERE l.staff_id = ? ORDER BY l.id DESC LIMIT 40', [$id]);
    $reviewers = [];
    foreach (Db::all('SELECT id, name FROM users') as $u) {
        $reviewers[(int) $u['id']] = $u['name'];
    }
    render('onboarding/office_one', ['staff' => $staff, 'prog' => $prog, 'person' => $person, 'pay' => $pay, 'payShown' => $payShown,
        'log' => $log, 'reviewers' => $reviewers, 'contacts' => onb_contacts(), 'title' => 'Onboarding: ' . $staff['name']]);
}

function onb_office_update(int $id): void
{
    Auth::requireAdmin();
    onb_tables();
    $staff = onb_staff_or_404($id);
    $what = (string) input('what', '');
    $back = '/onboarding/' . $id;
    $user = Auth::user();
    if ($what === 'terms') {
        $sd = (string) input('start_date', '');
        onb_person_save($id, ['role' => mb_substr((string) input('role', ''), 0, 80) ?: null,
            'start_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $sd) ? $sd : null,
            'terms_doc' => mb_substr((string) input('terms_doc', ''), 0, 190) ?: null]);
        audit('onb_terms', 'staff', $id);
        flash('Contract details saved.');
    } elseif ($what === 'required') {
        $req = (string) input('required', '1') === '1' ? 1 : 0;
        onb_person_save($id, ['required' => $req]);
        audit($req ? 'onb_required' : 'onb_not_required', 'staff', $id);
        flash($req ? $staff['name'] . ' needs to complete onboarding.' : $staff['name'] . ' doesn\'t need to complete onboarding.');
    } elseif ($what === 'review_sg') {
        if (empty($_POST['discussed'])) {
            flash('Tick to confirm the answers were discussed and any gaps corrected.', 'error');
            redirect($back);
        }
        $note = mb_substr(trim((string) input('note', '')), 0, 1000);
        Db::run("UPDATE onb_steps SET status = 'approved', reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE staff_id = ? AND step = 'safeguarding'", [Auth::id(), $note ?: null, $id]);
        Db::insert('onb_log', ['staff_id' => $id, 'step' => 'safeguarding', 'action' => 'reviewed', 'data' => $note ?: null, 'user_id' => Auth::id(), 'ip' => $_SERVER['REMOTE_ADDR'] ?? null]);
        audit('onb_sg_reviewed', 'staff', $id);
        flash('Safeguarding review recorded.');
    } elseif ($what === 'countersign') {
        $role = mb_substr(trim((string) input('cs_role', '')), 0, 80);
        if ($role === '') {
            flash('Enter your role to countersign.', 'error');
            redirect($back);
        }
        if (!onb_step_done(onb_step_rows($id)['contract'] ?? null)) {
            flash('The coach hasn\'t signed the contract yet.', 'error');
            redirect($back);
        }
        onb_person_save($id, ['countersign_name' => $user['name'] ?? '', 'countersign_role' => $role, 'countersigned_by' => Auth::id(), 'countersigned_at' => date('Y-m-d H:i:s')]);
        Db::run("UPDATE onb_steps SET status = 'approved', reviewed_by = ?, reviewed_at = NOW() WHERE staff_id = ? AND step = 'contract'", [Auth::id(), $id]);
        Db::insert('onb_log', ['staff_id' => $id, 'step' => 'contract', 'action' => 'countersigned', 'signed_name' => $user['name'] ?? '', 'user_id' => Auth::id(), 'ip' => $_SERVER['REMOTE_ADDR'] ?? null]);
        audit('onb_countersigned', 'staff', $id);
        flash('Contract countersigned.');
    } elseif ($what === 'redo') {
        $step = (string) input('step', '');
        if (!isset(onb_steps_def()[$step])) {
            not_found();
        }
        $note = mb_substr(trim((string) input('note', '')), 0, 500);
        Db::run("UPDATE onb_steps SET status = 'redo', reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE staff_id = ? AND step = ?", [Auth::id(), $note ?: null, $id, $step]);
        if ($step === 'contract') {
            onb_person_save($id, ['countersign_name' => null, 'countersign_role' => null, 'countersigned_by' => null, 'countersigned_at' => null]);
        }
        Db::insert('onb_log', ['staff_id' => $id, 'step' => $step, 'action' => 'redo', 'data' => $note ?: null, 'user_id' => Auth::id(), 'ip' => $_SERVER['REMOTE_ADDR'] ?? null]);
        audit('onb_redo', 'staff', $id, ['step' => $step]);
        flash('Sent back. ' . $staff['name'] . ' will be asked to do "' . onb_steps_def()[$step]['title'] . '" again.');
    }
    redirect($back);
}
