<?php
declare(strict_types=1);

/*
 * Website → Ops: catalansoccer.com form submissions.
 * The website posts each form here (alongside 6B) with the shared key from ops_app/intake.key.
 * New customers get a family + child; existing customers get a note. Every enquiry gets a follow-up task.
 */

const INTAKE_KEY_FILE = APP_ROOT . '/intake.key';
const WEB_ENQUIRY_BOARD = 'Web enquiries';

function api_json(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function intake_key_ok(): bool
{
    $key = is_file(INTAKE_KEY_FILE) ? trim((string) file_get_contents(INTAKE_KEY_FILE)) : '';
    $sent = (string) ($_SERVER['HTTP_X_OPS_KEY'] ?? '');
    return strlen($key) >= 32 && $sent !== '' && hash_equals($key, $sent);
}

function clean_phone(string $p): string
{
    $d = preg_replace('/\D+/', '', $p);
    if (str_starts_with($d, '44') && strlen($d) === 12) {
        $d = '0' . substr($d, 2);
    }
    if (strlen($d) === 10 && $d[0] === '7') {
        $d = '0' . $d;
    }
    return $d;
}

/** Accepts yyyy-mm-dd, dd/mm/yyyy or dd-mm-yyyy. */
function parse_dob(string $s): ?string
{
    $s = trim($s);
    foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y', '!d.m.Y', '!d/m/y'] as $f) {
        $dt = DateTime::createFromFormat($f, $s);
        if ($dt && $dt->format(ltrim($f, '!')) === $s && $dt < new DateTime('today') && $dt > new DateTime('-25 years')) {
            return $dt->format('Y-m-d');
        }
    }
    return null;
}

function find_family(string $email, string $phone): ?array
{
    if ($email !== '') {
        $f = Db::one("SELECT * FROM families WHERE LOWER(email) = ? OR LOWER(email2) = ? ORDER BY id LIMIT 1", [$email, $email]);
        if ($f) {
            return $f + ['_matched' => 'email'];
        }
    }
    if (strlen($phone) >= 10) {
        $last10 = substr($phone, -10);
        $f = Db::one(
            "SELECT * FROM families WHERE RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), 10) = ?
                OR RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(phone2, ''), ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), 10) = ? ORDER BY id LIMIT 1",
            [$last10, $last10]
        );
        if ($f) {
            return $f + ['_matched' => 'phone'];
        }
    }
    return null;
}

/** POST /api/web-enquiry */
function api_web_enquiry(): void
{
    if (!intake_key_ok()) {
        api_json(['ok' => false, 'error' => 'unauthorised'], 401);
    }
    $in = fn(string $k) => trim(mb_substr((string) ($_POST[$k] ?? ''), 0, 2000));
    $payload = array_map(fn($v) => is_string($v) ? mb_substr($v, 0, 2000) : $v, $_POST);
    $logId = Db::insert('web_enquiries', [
        'form_type' => mb_substr($in('form_type'), 0, 60) ?: null,
        'lead_type' => mb_substr($in('lead_type'), 0, 60) ?: null,
        'parent_name' => mb_substr($in('parent_name'), 0, 190) ?: null,
        'parent_email' => mb_substr(strtolower($in('parent_email')), 0, 190) ?: null,
        'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);

    try {
        $name = mb_substr($in('parent_name'), 0, 190);
        $email = strtolower(mb_substr($in('parent_email'), 0, 190));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email = '';
        }
        $phone = clean_phone($in('parent_mobile'));
        if ($name === '' && $email === '' && $phone === '') {
            Db::run("UPDATE web_enquiries SET outcome = 'ignored', error = 'no contact details' WHERE id = ?", [$logId]);
            api_json(['ok' => false, 'error' => 'no contact details'], 422);
        }

        $pdo = Db::pdo();
        $pdo->beginTransaction();
        $family = find_family($email, $phone);
        $createdFamily = false;
        if (!$family) {
            $familyId = Db::insert('families', [
                'kind' => 'parent',
                'name' => $name ?: ($email ?: $phone),
                'email' => $email ?: null,
                'phone' => $phone ?: null,
                'postcode' => mb_substr(strtoupper($in('postcode')), 0, 20) ?: null,
                'membership_status' => 'New Enquiry',
            ]);
            $createdFamily = true;
        } else {
            $familyId = (int) $family['id'];
            // Fill gaps only; never overwrite what staff have recorded.
            $fill = [];
            if (!$family['phone'] && $phone) {
                $fill['phone'] = $phone;
            } elseif ($phone && clean_phone((string) $family['phone']) !== $phone && !$family['phone2']) {
                $fill['phone2'] = $phone;
            }
            if (!$family['email'] && $email) {
                $fill['email'] = $email;
            }
            if (!$family['postcode'] && $in('postcode')) {
                $fill['postcode'] = mb_substr(strtoupper($in('postcode')), 0, 20);
            }
            if ($fill) {
                $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($fill)));
                Db::run("UPDATE families SET $sets, updated_at = NOW() WHERE id = ?", [...array_values($fill), $familyId]);
            }
        }

        // Child, unless the family already has one with that first name.
        $childId = null;
        $first = mb_substr($in('child_first_name'), 0, 120);
        if ($first !== '') {
            $childId = Db::value('SELECT id FROM children WHERE family_id = ? AND LOWER(first_name) = LOWER(?) LIMIT 1', [$familyId, $first]);
            if (!$childId) {
                $childId = Db::insert('children', [
                    'family_id' => $familyId,
                    'first_name' => $first,
                    'last_name' => mb_substr($in('child_last_name'), 0, 120) ?: null,
                    'date_of_birth' => parse_dob($in('child_dob')),
                    'ability' => mb_substr($in('child_ability'), 0, 120) ?: null,
                    'status' => 'Pending Player',
                ]);
            }
        }

        // Note with everything they told us.
        $lines = array_filter([
            'Website form' . ($in('form_type') ? ' (' . $in('form_type') . ')' : '') . ($in('lead_type') ? ' · ' . $in('lead_type') : ''),
            $in('interested_in') ? 'Interested in: ' . $in('interested_in') : '',
            $first ? 'Child: ' . trim($first . ' ' . $in('child_last_name')) . ($in('child_dob') ? ', DOB ' . $in('child_dob') : '') . ($in('child_ability') ? ', ' . $in('child_ability') : '') : '',
            $in('camp_week') ? 'Camp week: ' . $in('camp_week') : '',
            $in('available_days') ? 'Available days: ' . $in('available_days') : '',
            $phone ? 'Phone: ' . $phone : '',
            $email ? 'Email: ' . $email : '',
            $in('message') !== '' ? "\n" . $in('message') : '',
        ]);
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $familyId, 'body' => mb_substr(implode("\n", $lines), 0, 5000), 'author_name' => 'Website form']);

        $who = $name ?: ($email ?: $phone);
        $what = $in('interested_in') ?: ($in('form_type') ?: 'enquiry');
        // New business (a brand-new family) doesn't get a task: sales call every New Enquiry anyway. Existing customers still do. 5 Nov 2026
        if (!$createdFamily) {
            Db::insert('tasks', [
                'title' => ($createdFamily ? 'New web enquiry: ' : 'Web enquiry (existing customer): ') . $who . ' – ' . mb_substr($what, 0, 120),
                'board' => WEB_ENQUIRY_BOARD,
                'due_on' => date('Y-m-d'),
                'related_type' => 'family',
                'related_id' => $familyId,
            ]);
        }
        $outcome = $createdFamily ? 'new_family' : 'existing_family';
        Db::run('UPDATE web_enquiries SET outcome = ?, family_id = ?, child_id = ? WHERE id = ?', [$outcome, $familyId, $childId ?: null, $logId]);
        $pdo->commit();
        api_json(['ok' => true, 'outcome' => $outcome, 'family_id' => $familyId, 'child_id' => $childId ? (int) $childId : null]);
    } catch (Throwable $e) {
        if (Db::pdo()->inTransaction()) {
            Db::pdo()->rollBack();
        }
        Db::run("UPDATE web_enquiries SET outcome = 'error', error = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 255), $logId]);
        api_json(['ok' => false, 'error' => 'server error'], 500);
    }
}

/* ---------- Admin: list of website enquiries ---------- */

function admin_web_enquiries(): void
{
    Auth::requireAdmin();
    [$offset, $per, $page] = paging(50);
    $total = (int) Db::value('SELECT COUNT(*) FROM web_enquiries');
    $rows = Db::all(
        "SELECT w.*, f.name AS family FROM web_enquiries w LEFT JOIN families f ON f.id = w.family_id
         ORDER BY w.id DESC LIMIT $per OFFSET $offset"
    );
    // What 6B replied to each website form (written by the website's forms-functions.php).
    $sent6b = [];
    $logFile = APP_ROOT . '/storage/web-6b.log';
    if (is_readable($logFile)) {
        foreach (array_slice(file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -500) as $line) {
            $j = json_decode($line, true);
            if (is_array($j) && !empty($j['email'])) {
                $sent6b[$j['email']][] = $j;
            }
        }
    }
    foreach ($rows as $i => $r) {
        $rows[$i]['b6'] = null;
        foreach ($sent6b[strtolower(trim((string) $r['parent_email']))] ?? [] as $j) {
            if (abs(strtotime($j['t']) - strtotime($r['received_at'])) < 900) {
                $rows[$i]['b6'] = $j;
            }
        }
    }
    render('admin/web_enquiries', compact('rows', 'total', 'per', 'page') + [
        'title' => 'Website enquiries',
        'keyReady' => is_file(INTAKE_KEY_FILE) && strlen(trim((string) file_get_contents(INTAKE_KEY_FILE))) >= 32,
    ]);
}
