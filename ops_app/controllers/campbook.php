<?php
declare(strict_types=1);

/*
 * Book from inside a camp: find the parent (or add a new one), pick their children,
 * tick individual days or whole weeks, add Early KO / Extra Time, then go to their
 * camp account to take payment.
 */

function camp_book_camp(int $id): array
{
    return Db::one('SELECT * FROM camps WHERE id = ?', [$id]) ?? not_found();
}

/** GET /camps/{id}/book — step 1 (find the family) or step 2 (?family=ID, choose days). */
function camps_book(int $id): void
{
    Auth::require();
    $camp = camp_book_camp($id);
    $familyId = (int) input('family', 0);
    if (!$familyId) {
        $q = trim((string) input('q', ''));
        $results = [];
        if (mb_strlen($q) >= 2) {
            $like = '%' . $q . '%';
            $digits = preg_replace('/\D/', '', $q);
            $phone = strlen($digits) >= 6 ? '%' . substr($digits, -10) . '%' : '-none-';
            $results = Db::all(
                "SELECT f.id, f.name, f.email, f.phone, f.postcode, f.membership_status,
                    (SELECT GROUP_CONCAT(c.first_name ORDER BY c.first_name SEPARATOR ', ') FROM children c WHERE c.family_id = f.id) AS kids
                 FROM families f
                 WHERE f.name LIKE ? OR f.email LIKE ? OR f.postcode LIKE ?
                    OR REPLACE(REPLACE(COALESCE(f.phone, ''), ' ', ''), '+44', '0') LIKE ?
                    OR EXISTS (SELECT 1 FROM children c WHERE c.family_id = f.id AND CONCAT(c.first_name, ' ', COALESCE(c.last_name, '')) LIKE ?)
                 ORDER BY f.name LIMIT 25",
                [$like, $like, $like, $phone, $like]
            );
        }
        render('camps/book_find', compact('camp', 'q', 'results') + ['title' => 'New booking · ' . $camp['title']]);
        return;
    }

    $family = Db::one('SELECT * FROM families WHERE id = ?', [$familyId]) ?? not_found();
    $children = Db::all('SELECT * FROM children WHERE family_id = ? ORDER BY date_of_birth IS NULL, date_of_birth, first_name', [$familyId]);
    $days = camp_days($id);
    $weeks = [];
    foreach ($days as $d) {
        $weeks[$d['week']][] = $d;
    }
    $booked = [];
    if ($days && $children) {
        $in = "'" . implode("','", array_keys($days)) . "'";
        foreach (Db::all(
            "SELECT child_id, day, addon_am, addon_pm FROM camp_bookings WHERE family_id = ? AND cancelled = 0 AND day IN ($in)",
            [$familyId]
        ) as $b) {
            $booked[(int) $b['child_id']][$b['day']] = $b;
        }
    }
    $firstDay = array_key_first($days);
    foreach ($children as $i => $c) {
        $children[$i]['member'] = camp_is_member($c);
        $children[$i]['age'] = camp_age($c['date_of_birth'], $firstDay ?: 'today');
    }
    $pick = array_map('intval', (array) ($_GET['child'] ?? []));
    render('camps/book_days', compact('camp', 'family', 'children', 'weeks', 'booked', 'pick') + [
        'title' => 'New booking · ' . $family['name'], 'rates' => camp_rates(), 'today' => date('Y-m-d'),
    ]);
}

/** POST /camps/{id}/book — make the bookings, then on to the family's camp account to pay. */
function camps_book_save(int $id): void
{
    Auth::require();
    $camp = camp_book_camp($id);
    $family = Db::one('SELECT id, name FROM families WHERE id = ?', [(int) input('family', 0)]) ?? not_found();
    $fid = (int) $family['id'];
    $days = camp_days($id);
    $today = date('Y-m-d');
    $kids = [];
    foreach (Db::all('SELECT id, first_name FROM children WHERE family_id = ?', [$fid]) as $c) {
        $kids[(int) $c['id']] = $c;
    }
    $made = [];
    $summary = [];
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    foreach ((array) ($_POST['day'] ?? []) as $cid => $list) {
        $cid = (int) $cid;
        if (!isset($kids[$cid]) || !is_array($list)) {
            continue;
        }
        $am = array_flip((array) ($_POST['am'][$cid] ?? []));
        $pm = array_flip((array) ($_POST['pm'][$cid] ?? []));
        $n = 0;
        foreach (array_unique($list) as $d) {
            if (!isset($days[$d]) || $days[$d]['closed'] || $d < $today) {
                continue;
            }
            if (Db::value('SELECT 1 FROM camp_bookings WHERE child_id = ? AND day = ? AND cancelled = 0', [$cid, $d])) {
                continue; // already booked
            }
            // Put back a cancelled Ops booking (keeping anything still paid on it); old Camp CRM rows get a fresh booking.
            $existing = Db::one('SELECT id FROM camp_bookings WHERE child_id = ? AND day = ? AND cancelled = 1 AND legacy_id IS NULL ORDER BY id DESC LIMIT 1', [$cid, $d]);
            $a = isset($am[$d]) ? 1 : 0;
            $p = isset($pm[$d]) ? 1 : 0;
            if ($existing) {
                Db::run(
                    'UPDATE camp_bookings SET cancelled = 0, addon_am = ?, addon_pm = ?, family_id = ?, arrived_at = NULL, absent = 0, updated_at = NOW() WHERE id = ?',
                    [$a, $p, $fid, $existing['id']]
                );
                $made[] = (int) $existing['id'];
            } else {
                $made[] = (int) Db::insert('camp_bookings', ['day' => $d, 'child_id' => $cid, 'family_id' => $fid,
                    'addon_am' => $a, 'addon_pm' => $p, 'created_by' => Auth::id()]);
            }
            $n++;
        }
        if ($n) {
            $summary[] = $kids[$cid]['first_name'] . ' ' . $n . ' day' . ($n === 1 ? '' : 's');
            enrolment_note($cid, 'Booked onto ' . $camp['title'] . ': ' . $n . ' day' . ($n === 1 ? '' : 's') . '.');
            audit('camp_booked', 'child', $cid, ['camp' => $id, 'days' => $n]);
        }
    }
    $pdo->commit();
    if (!$made) {
        flash('No new days were ticked.', 'bad');
        redirect("/camps/$id/book?family=$fid");
    }
    flash('Booked: ' . implode(', ', $summary) . '. Take payment below.');
    redirect("/families/$fid/camps?" . http_build_query(['book' => $made]));
}

/** POST /camps/{id}/book/family — add a new parent (and first child) from the booking screen. */
function camps_book_family(int $id): void
{
    Auth::require();
    camp_book_camp($id);
    $name = trim((string) input('name', ''));
    $email = strtolower(trim((string) input('email', '')));
    $phone = trim((string) input('phone', ''));
    $first = trim((string) input('child_first', ''));
    if ($name === '' || ($email === '' && $phone === '')) {
        flash('Add the parent\'s name and an email or mobile number.', 'bad');
        redirect("/camps/$id/book");
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('That email address doesn\'t look right.', 'bad');
        redirect("/camps/$id/book");
    }
    // Don't make a duplicate: same email, or same last 10 digits of the mobile.
    $digits = substr(preg_replace('/\D/', '', $phone), -10);
    $dupe = null;
    if ($email !== '') {
        $dupe = Db::value('SELECT id FROM families WHERE LOWER(email) = ? OR LOWER(email2) = ? LIMIT 1', [$email, $email]);
    }
    if (!$dupe && strlen($digits) === 10) {
        $dupe = Db::value(
            "SELECT id FROM families WHERE RIGHT(REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), ' ', ''), '-', ''), '+', ''), 10) = ?
                OR RIGHT(REPLACE(REPLACE(REPLACE(COALESCE(phone2, ''), ' ', ''), '-', ''), '+', ''), 10) = ? LIMIT 1",
            [$digits, $digits]
        );
    }
    if ($dupe) {
        flash('That parent is already in Ops, so we\'ve picked their account.');
        redirect("/camps/$id/book?family=" . (int) $dupe);
    }
    $fid = (int) Db::insert('families', [
        'kind' => 'parent',
        'name' => mb_substr($name, 0, 190),
        'email' => $email !== '' ? mb_substr($email, 0, 190) : null,
        'phone' => $phone !== '' ? mb_substr($phone, 0, 40) : null,
        'postcode' => trim((string) input('postcode', '')) !== '' ? mb_substr(strtoupper(trim((string) input('postcode', ''))), 0, 20) : null,
        'membership_status' => 'Camp Customer',
    ]);
    audit('family_created', 'family', $fid, ['from' => 'camp booking']);
    $child = $first !== '' ? camp_book_add_child($fid) : 0;
    flash($name . ' added.' . ($child ? '' : ' Now add their child.'));
    redirect("/camps/$id/book?family=$fid" . ($child ? "&child[]=$child" : ''));
}

/** POST /camps/{id}/book/child — add a child to the family from the booking screen. */
function camps_book_child(int $id): void
{
    Auth::require();
    camp_book_camp($id);
    $fid = (int) (Db::one('SELECT id FROM families WHERE id = ?', [(int) input('family', 0)]) ?? not_found())['id'];
    $child = camp_book_add_child($fid);
    if (!$child) {
        flash('Add the child\'s first name.', 'bad');
    }
    redirect("/camps/$id/book?family=$fid" . ($child ? "&child[]=$child" : ''));
}

function camp_book_add_child(int $fid): int
{
    $first = trim((string) input('child_first', ''));
    if ($first === '') {
        return 0;
    }
    $last = trim((string) input('child_last', ''));
    $dob = trim((string) input('child_dob', ''));
    $dob = valid_date($dob) ? $dob : null;
    $cid = (int) Db::insert('children', [
        'family_id' => $fid,
        'first_name' => mb_substr($first, 0, 120),
        'last_name' => $last !== '' ? mb_substr($last, 0, 120) : null,
        'date_of_birth' => $dob,
    ]);
    $notes = trim((string) input('child_medical', ''));
    if ($notes !== '') {
        // [M!] makes it show in red on the register, like the Camp CRM medical flags.
        Db::run('UPDATE children SET camp_notes = ? WHERE id = ?', ['[M!] ' . mb_substr($notes, 0, 2000), $cid]);
    }
    audit('child_created', 'child', $cid, ['from' => 'camp booking']);
    return $cid;
}
