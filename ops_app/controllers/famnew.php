<?php
declare(strict_types=1);

/*
 * New family by hand (20 Oct 2026): Families → "+ New family". Same details as Edit contact details, plus an
 * optional first child. Warns about a likely duplicate (same email or phone) before saving. The CS number is
 * given automatically when the family is saved (cs_after_family_insert), and a note records who added it.
 */

/** Families that already use one of these emails or phone numbers. */
function famnew_dupes(array $d): array
{
    $conds = [];
    $params = [];
    foreach (['email', 'email2'] as $k) {
        if (!empty($d[$k])) {
            $conds[] = '(LOWER(email) = ? OR LOWER(email2) = ?)';
            array_push($params, $d[$k], $d[$k]);
        }
    }
    foreach (['phone', 'phone2'] as $k) {
        $digits = substr(preg_replace('/\D/', '', (string) ($d[$k] ?? '')), -10);
        if (strlen($digits) >= 9) {
            $conds[] = "(RIGHT(REGEXP_REPLACE(COALESCE(phone, ''), '[^0-9]', ''), 10) = ? OR RIGHT(REGEXP_REPLACE(COALESCE(phone2, ''), '[^0-9]', ''), 10) = ?)";
            array_push($params, $digits, $digits);
        }
    }
    if (!$conds) {
        return [];
    }
    return Db::all('SELECT id, name, legacy_id, membership_status, email, phone FROM families WHERE ' . implode(' OR ', $conds) . ' ORDER BY id DESC LIMIT 5', $params);
}

/** GET /families/new */
function families_new(): void
{
    Auth::require();
    $family = ['name' => '', 'email' => '', 'email2' => '', 'phone' => '', 'phone2' => '', 'address1' => '', 'address2' => '',
        'city' => '', 'postcode' => '', 'membership_status' => 'New Enquiry', 'dd_status' => '', 'kind' => 'parent', 'privacy_consent' => ''];
    render('families/new', family_form_options($family) + ['family' => $family, 'child' => ['first_name' => '', 'last_name' => '', 'date_of_birth' => ''],
        'errors' => [], 'dupes' => [], 'title' => 'New family']);
}

/** POST /families/new */
function families_create(): void
{
    Auth::require();
    [$d, $errors] = family_form_input();
    $d['legacy_id'] = null; // Ops gives the CS number itself
    $child = [
        'first_name' => mb_substr(trim((string) input('child_first_name', '')), 0, 120),
        'last_name' => mb_substr(trim((string) input('child_last_name', '')), 0, 120),
        'date_of_birth' => (string) input('date_of_birth', ''),
    ];
    if ($child['date_of_birth'] !== '' && (!valid_date($child['date_of_birth']) || $child['date_of_birth'] >= date('Y-m-d'))) {
        $errors['child_date_of_birth'] = 'Check the date of birth.';
    }
    if (empty($d['email']) && empty($d['phone'])) {
        $errors['email'] = 'Add an email or a phone number so we can contact them.';
    }
    $dupes = !$errors && input('confirm_duplicate') !== '1' ? famnew_dupes($d) : [];
    if ($errors || $dupes) {
        render('families/new', family_form_options($d) + ['family' => array_map(fn($v) => $v ?? '', $d), 'child' => $child,
            'errors' => $errors, 'dupes' => $dupes, 'title' => 'New family']);
        return;
    }
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $id = Db::insert('families', $d + ['created_by' => Auth::id()]);
        $kid = null;
        if ($child['first_name'] !== '') {
            $kid = Db::insert('children', ['family_id' => $id, 'first_name' => $child['first_name'],
                'last_name' => $child['last_name'] !== '' ? $child['last_name'] : (trim((string) strrchr(' ' . $d['name'], ' ')) ?: null),
                'date_of_birth' => $child['date_of_birth'] !== '' ? $child['date_of_birth'] : null, 'status' => 'Pending Player']);
        }
        $me = (string) Db::value('SELECT name FROM users WHERE id = ?', [Auth::id()]) ?: 'Ops';
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $id, 'user_id' => Auth::id(),
            'body' => 'Family added in Ops by ' . $me . ($kid ? ' with child ' . $child['first_name'] : '') . '.']);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('family_created', 'family', $id, ['child' => $kid]);
    $cs = Db::value('SELECT legacy_id FROM families WHERE id = ?', [$id]);
    flash($d['name'] . ' added' . ($cs ? ' as CS' . $cs : '') . '.');
    redirect("/families/$id");
}