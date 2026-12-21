<?php
declare(strict_types=1);

const CALL_OUTCOMES = ['Connected', 'Converted', 'Hot Lead', 'Failed', 'Dodged', 'Left message'];

/** Quick audience filters on the Families screen: key => [label, SQL condition on f]. */
function family_audiences(): array
{
    return [
        'new' => ['New enquiries', "f.membership_status = 'New Enquiry'"],
        'hot' => ['Hot leads', 'f.hot_lead = 1'],
        'active' => ['Active members', "(f.membership_status LIKE 'Active Member%' OR f.membership_status LIKE 'Not Renewing%')"],
    ];
}

function families_show(int $id): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $children = Db::all('SELECT * FROM children WHERE family_id = ? ORDER BY first_name', [$id]);
    $enrolments = Db::all(
        "SELECT e.*, p.name AS programme, p.status AS programme_status, p.ends_on, c.first_name
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
         WHERE e.family_id = ? OR c.family_id = ?
         ORDER BY p.status = 'live' DESC, p.ends_on DESC LIMIT 30",
        [$id, $id]
    );
    $invoices = Db::all(
        'SELECT i.*, p.name AS programme FROM invoices i LEFT JOIN programmes p ON p.id = i.programme_id
         WHERE i.family_id = ? ORDER BY i.issued_on DESC LIMIT 20',
        [$id]
    );
    $notes = Db::all(
        "SELECT n.*, COALESCE(u.name, n.author_name) AS author FROM notes n LEFT JOIN users u ON u.id = n.user_id
         WHERE n.related_type = 'family' AND n.related_id = ? ORDER BY n.created_at DESC LIMIT 60",
        [$id]
    );
    $calls = Db::all(
        'SELECT c.*, COALESCE(u.name, c.caller_name) AS author FROM calls c LEFT JOIN users u ON u.id = c.user_id
         WHERE c.family_id = ? ORDER BY c.called_at DESC LIMIT 60',
        [$id]
    );
    $tasks = Db::all("SELECT * FROM tasks WHERE related_type = 'family' AND related_id = ? AND done_at IS NULL", [$id]);

    render('families/show', compact('family', 'children', 'enrolments', 'invoices', 'notes', 'calls', 'tasks') + [
        'title' => $family['name'],
        'outcomes' => CALL_OUTCOMES,
    ]);
}

function add_note(string $type, int $id, string $back): void
{
    Auth::require();
    $body = (string) input('body', '');
    if ($body !== '') {
        Db::insert('notes', ['related_type' => $type, 'related_id' => $id, 'body' => mb_substr($body, 0, 5000), 'user_id' => Auth::id(), 'whatsapp' => input('whatsapp') ? 1 : 0]);
        flash('Note added.');
    }
    redirect($back);
}

function families_add_note(int $id): void
{
    add_note('family', $id, "/families/$id");
}

function families_log_call(int $id): void
{
    Auth::require();
    $outcome = (string) input('outcome', '');
    if (!in_array($outcome, CALL_OUTCOMES, true)) {
        flash('Pick a call outcome.', 'bad');
        redirect("/families/$id");
    }
    Db::insert('calls', [
        'family_id' => $id,
        'outcome' => $outcome,
        'notes' => mb_substr((string) (input('notes', '') ?: input('body', '')), 0, 5000) ?: null,
        'whatsapp' => input('whatsapp') ? 1 : 0,
        'user_id' => Auth::id(),
    ]);
    // A Hot Lead call tags the family; a Converted call takes the tag off.
    if ($outcome === 'Hot Lead' || $outcome === 'Converted') {
        Db::run('UPDATE families SET hot_lead = ? WHERE id = ?', [$outcome === 'Hot Lead' ? 1 : 0, $id]);
    }
    flash('Call logged.' . ($outcome === 'Hot Lead' ? ' Tagged as a hot lead.' : ($outcome === 'Converted' ? ' Hot lead tag removed.' : '')));
    redirect("/families/$id");
}

function children_show(int $id): void
{
    Auth::require();
    $child = Db::one('SELECT c.*, f.name AS family_name FROM children c LEFT JOIN families f ON f.id = c.family_id WHERE c.id = ?', [$id]) ?? not_found();
    $enrolments = Db::all(
        "SELECT e.*, p.name AS programme, p.status AS programme_status, p.starts_on, p.ends_on,
                (SELECT COUNT(*) FROM attendance a JOIN sessions s ON s.id = a.session_id
                  WHERE s.programme_id = p.id AND a.child_id = e.child_id AND a.attended IS NOT NULL) AS marked,
                (SELECT COUNT(*) FROM attendance a JOIN sessions s ON s.id = a.session_id
                  WHERE s.programme_id = p.id AND a.child_id = e.child_id AND a.attended = 1) AS present
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id
         WHERE e.child_id = ? ORDER BY e.status = 'active' DESC, p.ends_on DESC",
        [$id]
    );
    $notes = Db::all(
        "SELECT n.*, COALESCE(u.name, n.author_name) AS author FROM notes n LEFT JOIN users u ON u.id = n.user_id
         WHERE n.related_type = 'child' AND n.related_id = ? ORDER BY n.created_at DESC LIMIT 30",
        [$id]
    );
    $showMedical = input('medical') === '1';
    if ($showMedical) {
        audit('view_medical', 'child', $id);
    }
    $classes = enrollable_classes();
    $movedTo = [];
    foreach ($enrolments as $en) {
        if ($en['moved_to']) {
            $movedTo[(int) $en['moved_to']] = (string) Db::value('SELECT name FROM programmes WHERE id = ?', [$en['moved_to']]);
        }
    }
    render('children/show', compact('child', 'enrolments', 'notes', 'showMedical', 'classes', 'movedTo') + [
        'title' => trim($child['first_name'] . ' ' . $child['last_name']),
    ]);
}

function children_add_note(int $id): void
{
    add_note('child', $id, "/children/$id");
}

/* ---------- Add / edit a child ---------- */

const CHILD_STATUSES = ['Active', 'Pending Player', 'Inactive Player'];
const CHILD_ABILITIES = ['Beginner', 'Intermediate', 'Advanced', 'Beginner / Confidence & Character',
    'Intermediate / Fun & Social', 'Academy / Skill Development', 'NA / All Above'];

/** Live and pending classes with how full they are, for the enrol dropdown. */
function enrollable_classes(): array
{
    $rows = Db::all(
        "SELECT p.id, p.name, p.status, p.type, p.capacity, p.price, p.day_of_week, p.starts_on, p.ends_on,
                (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active') AS enrolled
         FROM programmes p
         WHERE p.archived = 0 AND (p.ends_on IS NULL OR p.ends_on >= CURDATE() OR p.id IN (" . nm_ids_sql() . "))
           AND (p.status IN ('live','pending') OR (p.status = 'complete' AND p.name LIKE '%lapse%') OR p.id IN (" . nm_ids_sql() . "))
         ORDER BY p.status = 'live' DESC, p.name"
    );
    return classes_in_day_order($rows);
}

/** Sort classes like the weekly timetable (2 Nov 2026): live first, then Monday to Sunday, start time, pitch, name. */
function classes_in_day_order(array $rows): array
{
    $days = ['monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6, 'sunday' => 7];
    $key = function (array $p) use ($days): array {
        $name = (string) ($p['name'] ?? '');
        $day = strtolower(trim((string) ($p['day_of_week'] ?? '')));
        if (!isset($days[$day]) && preg_match('/\b(monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b/i', $name, $m)) {
            $day = strtolower($m[1]);
        }
        $mins = 9999;
        if (preg_match('/(?<!\d)(\d{1,2})[.:](\d{2})\s*(am|pm)?/i', preg_replace('/^\s*[A-Za-z]{1,3}\d+\.*\s*/', '', $name), $m)) {
            $h = (int) $m[1];
            $ap = strtolower($m[3] ?? '');
            if ($ap === 'pm' && $h < 12) {
                $h += 12;
            } elseif ($ap === '' && $h >= 1 && $h <= 7) {
                $h += 12; // "4.30" is the afternoon
            }
            $mins = $h * 60 + (int) $m[2];
        }
        $pitch = preg_match('/\bP(\d{1,3})\b/', $name, $m) ? (int) $m[1] : 999;
        return [($p['status'] ?? '') === 'live' ? 0 : 1, $days[$day] ?? 8, $mins, $pitch, strtolower($name)];
    };
    usort($rows, fn($a, $b) => $key($a) <=> $key($b));
    return $rows;
}

/** Read and validate the child form. Returns [data, errors]. */
function child_form_input(): array
{
    $d = [
        'first_name' => mb_substr((string) input('first_name', ''), 0, 120),
        'last_name' => mb_substr((string) input('last_name', ''), 0, 120),
        'date_of_birth' => (string) input('date_of_birth', ''),
        'status' => (string) input('status', 'Active'),
        'ability' => mb_substr((string) input('ability', ''), 0, 120),
        'kit' => mb_substr((string) input('kit', ''), 0, 120),
        'medical_info' => mb_substr((string) input('medical_info', ''), 0, 5000),
    ];
    $errors = [];
    if ($d['first_name'] === '') {
        $errors['first_name'] = 'Enter a first name.';
    }
    if ($d['date_of_birth'] !== '') {
        $dt = DateTime::createFromFormat('!Y-m-d', $d['date_of_birth']);
        if (!$dt || $dt->format('Y-m-d') !== $d['date_of_birth']) {
            $errors['date_of_birth'] = 'Enter a real date.';
        } elseif ($dt > new DateTime('today')) {
            $errors['date_of_birth'] = 'Date of birth can\'t be in the future.';
        } elseif ($dt < new DateTime('-25 years')) {
            $errors['date_of_birth'] = 'That makes them over 25 — check the year.';
        }
    }
    if (!in_array($d['status'], CHILD_STATUSES, true)) {
        $d['status'] = 'Active';
    }
    foreach ($d as $k => $v) {
        if ($v === '') {
            $d[$k] = null;
        }
    }
    return [$d, $errors];
}

function children_new(int $familyId): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$familyId]) ?? not_found();
    // Suggest the surname most of the siblings use.
    $surname = (string) Db::value(
        "SELECT last_name FROM children WHERE family_id = ? AND last_name <> '' GROUP BY last_name ORDER BY COUNT(*) DESC LIMIT 1",
        [$familyId]
    );
    $siblings = Db::all('SELECT first_name, last_name, date_of_birth FROM children WHERE family_id = ? ORDER BY first_name', [$familyId]);
    render('children/form', [
        'family' => $family,
        'child' => ['first_name' => '', 'last_name' => $surname, 'date_of_birth' => '', 'status' => 'Active',
                    'ability' => '', 'kit' => '', 'medical_info' => ''],
        'siblings' => $siblings,
        'classes' => enrollable_classes(),
        'programmeId' => (int) input('class', 0),
        'errors' => [],
        'mode' => 'new',
        'title' => 'Add child · ' . $family['name'],
    ]);
}

function children_create(int $familyId): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$familyId]) ?? not_found();
    [$d, $errors] = child_form_input();
    $programmeId = (int) input('programme_id', 0);
    $programme = null;
    if ($programmeId) {
        $programme = Db::one("SELECT * FROM programmes WHERE id = ? AND archived = 0 AND status IN ('live','pending')", [$programmeId]);
        if (!$programme) {
            $errors['programme_id'] = 'That class is no longer open. Pick another.';
        }
    }
    // Same first name and date of birth already in this family = probably a double submit.
    if (!$errors) {
        $dupe = Db::value(
            'SELECT id FROM children WHERE family_id = ? AND first_name = ? AND (date_of_birth <=> ?)',
            [$familyId, $d['first_name'], $d['date_of_birth']]
        );
        if ($dupe && input('confirm_duplicate') !== '1') {
            $errors['duplicate'] = (int) $dupe;
        }
    }
    if ($errors) {
        $siblings = Db::all('SELECT first_name, last_name, date_of_birth FROM children WHERE family_id = ? ORDER BY first_name', [$familyId]);
        render('children/form', [
            'family' => $family, 'child' => array_map(fn($v) => $v ?? '', $d), 'siblings' => $siblings,
            'classes' => enrollable_classes(), 'programmeId' => $programmeId, 'errors' => $errors,
            'mode' => 'new', 'title' => 'Add child · ' . $family['name'],
        ]);
        return;
    }

    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $childId = Db::insert('children', $d + ['family_id' => $familyId]);
        $invoiceId = null;
        $amount = $programme ? enrol_invoice_amount($programme) : null;
        if ($programme) {
            $enrolmentId = Db::insert('enrolments', [
                'programme_id' => $programme['id'], 'child_id' => $childId, 'family_id' => $familyId,
                'status' => 'active', 'joined_on' => date('Y-m-d'),
            ]);
            if (input('raise_invoice') === '1' && $amount !== null && $amount > 0) {
                $invoiceId = invoice_create([
                    'family_id' => $familyId, 'programme_id' => $programme['id'], 'enrolment_id' => $enrolmentId,
                    'description' => null, 'total' => $amount,
                    'method' => $family['dd_status'] === 'DD' ? 'DIRECT_DEBIT' : null, 'issued_on' => date('Y-m-d'), 'notes' => enrol_invoice_note($programme, $amount),
                ]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    audit('child_created', 'child', $childId, ['family_id' => $familyId, 'programme_id' => $programme['id'] ?? null]);
    $name = trim($d['first_name'] . ' ' . ($d['last_name'] ?? ''));
    flash($programme ? "$name added and enrolled in {$programme['name']}." . ($invoiceId ? ' Invoice raised for ' . money($amount) . '.' : '') : "$name added to the family.");
    redirect("/families/$familyId");
}

function children_edit(int $id): void
{
    Auth::require();
    $child = Db::one('SELECT * FROM children WHERE id = ?', [$id]) ?? not_found();
    $family = $child['family_id'] ? Db::one('SELECT * FROM families WHERE id = ?', [$child['family_id']]) : null;
    audit('view_medical', 'child', $id, ['via' => 'edit']);
    render('children/form', [
        'family' => $family, 'child' => array_map(fn($v) => $v ?? '', $child), 'siblings' => [],
        'classes' => [], 'programmeId' => 0, 'errors' => [], 'mode' => 'edit',
        'title' => 'Edit ' . trim($child['first_name'] . ' ' . $child['last_name']),
    ]);
}

function children_update(int $id): void
{
    Auth::require();
    $child = Db::one('SELECT * FROM children WHERE id = ?', [$id]) ?? not_found();
    [$d, $errors] = child_form_input();
    if ($errors) {
        $family = $child['family_id'] ? Db::one('SELECT * FROM families WHERE id = ?', [$child['family_id']]) : null;
        render('children/form', [
            'family' => $family, 'child' => array_map(fn($v) => $v ?? '', $d + ['id' => $id]), 'siblings' => [],
            'classes' => [], 'programmeId' => 0, 'errors' => $errors, 'mode' => 'edit', 'title' => 'Edit child',
        ]);
        return;
    }
    $changed = array_keys(array_filter($d, fn($v, $k) => (string) $v !== (string) ($child[$k] ?? ''), ARRAY_FILTER_USE_BOTH));
    if ($changed) {
        $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($d)));
        Db::run("UPDATE children SET $sets, updated_at = NOW() WHERE id = ?", [...array_values($d), $id]);
        audit('child_updated', 'child', $id, ['fields' => $changed]);
        flash('Changes saved.');
    } else {
        flash('Nothing changed.');
    }
    redirect("/children/$id");
}

/** Turn the "Hot lead" tag on or off for a family. */
function families_toggle_hot(int $id): void
{
    Auth::require();
    $f = Db::one('SELECT id, hot_lead FROM families WHERE id = ?', [$id]) ?? not_found();
    $on = (int) !$f['hot_lead'];
    Db::run('UPDATE families SET hot_lead = ?, updated_at = NOW() WHERE id = ?', [$on, $id]);
    audit($on ? 'hot_lead_on' : 'hot_lead_off', 'family', $id);
    flash($on ? 'Tagged as a hot lead.' : 'Hot lead tag removed.');
    redirect("/families/$id");
}

/* ---------- Edit family contact details ---------- */

/** Fields on the family edit form, with a label used in the change note. */
const FAMILY_FIELDS = [
    'name' => 'Name', 'legacy_id' => 'CS Ref', 'email' => 'Email', 'email2' => 'Email 2', 'phone' => 'Phone', 'phone2' => 'Phone 2',
    'address1' => 'Address line 1', 'address2' => 'Address line 2', 'city' => 'Town/city', 'postcode' => 'Postcode',
    'membership_status' => 'Membership status', 'dd_status' => 'Direct Debit', 'kind' => 'Type', 'privacy_consent' => 'Privacy consent',
];
const FAMILY_KINDS = ['parent' => 'Parent / family', 'coach' => 'Coach', 'supplier' => 'Supplier', 'other' => 'Other'];

/** Choices for the status and Direct Debit dropdowns: whatever is already in use, plus the current value. */
function family_form_options(array $family): array
{
    $statuses = array_map(fn($s) => ['v' => $s], customer_statuses()); // the list from Admin → Customer statuses
    $dd = Db::all("SELECT DISTINCT dd_status AS v FROM families WHERE dd_status IS NOT NULL AND dd_status <> '' ORDER BY v");
    $statuses = array_column($statuses, 'v');
    $dd = array_column($dd, 'v');
    if (!in_array('New Enquiry', $statuses, true)) {
        $statuses[] = 'New Enquiry';
    }
    $cur = (string) ($family['membership_status'] ?? '');
    if ($cur !== '' && !in_array($cur, $statuses, true)) {
        $statuses[] = $cur;
    }
    $cur = (string) ($family['dd_status'] ?? '');
    if ($cur !== '' && !in_array($cur, $dd, true)) {
        $dd[] = $cur;
    }
    return ['statuses' => $statuses, 'ddOptions' => $dd];
}

/** Read and validate the family form. Returns [data, errors]. */
function family_form_input(): array
{
    $t = fn(string $k, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) input($k, ''))), 0, $max);
    $d = [
        'name' => $t('name', 190),
        'email' => mb_strtolower($t('email', 190)),
        'email2' => mb_strtolower($t('email2', 190)),
        'phone' => $t('phone', 40),
        'phone2' => $t('phone2', 40),
        'address1' => $t('address1', 190),
        'address2' => $t('address2', 190),
        'city' => $t('city', 120),
        'postcode' => mb_strtoupper($t('postcode', 20)),
        'membership_status' => $t('membership_status', 80),
        'dd_status' => $t('dd_status', 20),
        'kind' => (string) input('kind', 'parent'),
        'legacy_id' => preg_replace('/^CS\s*#?/i', '', trim((string) input('legacy_id', ''))),
        'privacy_consent' => input('privacy_consent') === '1' ? 1 : 0,
    ];
    $errors = [];
    if ($d['name'] === '') {
        $errors['name'] = 'Enter a name for the family.';
    }
    foreach (['email', 'email2'] as $k) {
        if ($d[$k] !== '' && !filter_var($d[$k], FILTER_VALIDATE_EMAIL)) {
            $errors[$k] = 'That doesn\'t look like an email address.';
        }
    }
    foreach (['phone', 'phone2'] as $k) {
        if ($d[$k] !== '' && !preg_match('/^[0-9 +()\-]{6,}$/', $d[$k])) {
            $errors[$k] = 'Use numbers, spaces and + only.';
        }
    }
    if ($d['legacy_id'] !== '' && !preg_match('/^\d{1,9}$/', $d['legacy_id'])) {
        $errors['legacy_id'] = 'CS Ref should be just the 6B number, e.g. 22536.';
    }
    // Tidy a UK postcode into "LS4 2AW" form if it looks like one.
    $pc = str_replace(' ', '', $d['postcode']);
    if (preg_match('/^([A-Z]{1,2}[0-9][A-Z0-9]?)([0-9][A-Z]{2})$/', $pc, $m)) {
        $d['postcode'] = $m[1] . ' ' . $m[2];
    }
    if (!isset(FAMILY_KINDS[$d['kind']])) {
        $d['kind'] = 'parent';
    }
    foreach ($d as $k => $v) {
        if ($v === '' && $k !== 'name') {
            $d[$k] = null;
        }
    }
    return [$d, $errors];
}

function families_edit(int $id): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    render('families/form', family_form_options($family) + [
        'family' => array_map(fn($v) => $v ?? '', $family),
        'errors' => [],
        'title' => 'Edit ' . $family['name'],
    ]);
}

function families_update(int $id): void
{
    Auth::require();
    $family = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    [$d, $errors] = family_form_input();

    // A CS Ref can only belong to one family.
    if (!isset($errors['legacy_id']) && $d['legacy_id'] !== null) {
        $taken = Db::one('SELECT id, name FROM families WHERE legacy_id = ? AND id <> ?', [(int) $d['legacy_id'], $id]);
        if ($taken) {
            $errors['legacy_id'] = 'CS Ref ' . $d['legacy_id'] . ' is already on ' . $taken['name'] . ' (Ops family #' . $taken['id'] . ').';
        }
    }

    // Same email on another family = maybe a duplicate record. Warn, but allow saving if confirmed.
    if (!$errors && $d['email'] && $d['email'] !== mb_strtolower((string) $family['email'])) {
        $other = Db::one('SELECT id, name FROM families WHERE id <> ? AND (LOWER(email) = ? OR LOWER(email2) = ?) LIMIT 1', [$id, $d['email'], $d['email']]);
        if ($other && input('confirm_duplicate') !== '1') {
            $errors['duplicate'] = $other;
        }
    }
    if ($errors) {
        render('families/form', family_form_options($family) + [
            'family' => array_map(fn($v) => $v ?? '', $d + ['id' => $id]),
            'errors' => $errors,
            'title' => 'Edit ' . $family['name'],
        ]);
        return;
    }

    $changed = array_keys(array_filter($d, fn($v, $k) => (string) $v !== (string) ($family[$k] ?? ''), ARRAY_FILTER_USE_BOTH));
    if (!$changed) {
        flash('Nothing changed.');
        redirect("/families/$id");
    }
    $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($d)));
    Db::run("UPDATE families SET $sets, updated_at = NOW() WHERE id = ?", [...array_values($d), $id]);

    $show = function (string $k, $v): string {
        if ($k === 'privacy_consent') {
            return $v ? 'Yes' : 'No';
        }
        if ($k === 'kind') {
            return FAMILY_KINDS[$v] ?? (string) $v;
        }
        return ($v === null || $v === '') ? '(blank)' : (string) $v;
    };
    $lines = [];
    $from = [];
    foreach ($changed as $k) {
        $lines[] = FAMILY_FIELDS[$k] . ': ' . $show($k, $family[$k]) . ' → ' . $show($k, $d[$k]);
        $from[$k] = $family[$k];
    }
    Db::insert('notes', [
        'related_type' => 'family', 'related_id' => $id, 'user_id' => Auth::id(),
        'body' => mb_substr("Contact details updated\n" . implode("\n", $lines), 0, 5000),
    ]);
    audit('family_updated', 'family', $id, ['fields' => $changed, 'from' => $from]);
    flash('Contact details saved.');
    redirect("/families/$id");
}