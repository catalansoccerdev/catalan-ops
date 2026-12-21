<?php
declare(strict_types=1);

/*
 * Camp CRM spam (23 Oct 2026). The old Camp CRM collected thousands of fake "customers" from bots filling in the
 * website camp form (before the website's spam filter). The camp copy turned each one into an Ops family
 * ("Camp Customer"). A real camp customer has at least one camp booking or payment; the spam ones have none.
 * GET /admin/camp-spam = preview (admin, JSON); POST = delete them (only families with nothing else on them).
 */

/** Ops families made by the camp copy that have no camp history and nothing else on them (worked out in PHP: quick). */
function campspam_candidates(): array
{
    $fams = Db::all(
        "SELECT f.id, f.name, f.email, f.phone, f.created_at, COALESCE(f.camp_credit, 0) AS credit
         FROM camp_customer_map m JOIN families f ON f.id = m.family_id
         WHERE m.matched_by = 'new' AND f.membership_status = 'Camp Customer' GROUP BY f.id ORDER BY f.id DESC"
    );
    $busy = [];
    foreach ([
        'SELECT DISTINCT family_id AS id FROM camp_bookings WHERE family_id IS NOT NULL',
        'SELECT DISTINCT c.family_id AS id FROM camp_bookings b JOIN children c ON c.id = b.child_id',
        'SELECT DISTINCT family_id AS id FROM camp_ledger WHERE family_id IS NOT NULL',
        'SELECT DISTINCT family_id AS id FROM enrolments WHERE family_id IS NOT NULL',
        'SELECT DISTINCT c.family_id AS id FROM enrolments e JOIN children c ON c.id = e.child_id',
        'SELECT DISTINCT family_id AS id FROM invoices WHERE family_id IS NOT NULL',
        'SELECT DISTINCT family_id AS id FROM sales WHERE family_id IS NOT NULL',
        'SELECT DISTINCT family_id AS id FROM calls WHERE family_id IS NOT NULL',
        "SELECT DISTINCT related_id AS id FROM notes WHERE related_type = 'family' AND user_id IS NOT NULL",
        "SELECT DISTINCT related_id AS id FROM tasks WHERE related_type = 'family'",
        'SELECT DISTINCT family_id AS id FROM web_enquiries WHERE family_id IS NOT NULL',
    ] as $sql) {
        foreach (Db::all($sql) as $r) {
            $busy[(int) $r['id']] = true;
        }
    }
    return array_values(array_filter($fams, fn($f) => !isset($busy[(int) $f['id']]) && abs((float) $f['credit']) < 0.005));
}

/** GET /admin/camp-spam */
function admin_camp_spam(): void
{
    Auth::requireAdmin();
    @set_time_limit(120);
    $rows = campspam_candidates();
    $all = (int) Db::value("SELECT COUNT(*) FROM camp_customer_map m JOIN families f ON f.id = m.family_id WHERE m.matched_by = 'new' AND f.membership_status = 'Camp Customer'");
    $uk = 0;
    foreach ($rows as $r) {
        if (preg_match('/^(\+?44|0)7\d{9}$/', preg_replace('/[\s()-]/', '', (string) $r['phone']))) {
            $uk++;
        }
    }
    api_json(['camp_copy_families' => $all, 'no_history' => count($rows), 'with_uk_mobile' => $uk,
        'sample' => array_map(fn($r) => $r['id'] . ' | ' . $r['name'] . ' | ' . $r['email'] . ' | ' . $r['phone'] . ' | ' . $r['created_at'], array_slice($rows, 0, 60)),
        'uk_mobiles' => array_values(array_map(fn($r) => $r['id'] . ' | ' . $r['name'] . ' | ' . $r['email'] . ' | ' . $r['phone'],
            array_filter($rows, fn($r) => preg_match('/^(\+?44|0)7\d{9}$/', preg_replace('/[\s()-]/', '', (string) $r['phone']))))),
    ]);
}

/** A UK phone number (mobile or landline), whatever the spacing or +44. */
function campspam_uk_phone(?string $p): bool
{
    $d = preg_replace('/\D/', '', (string) $p);
    if (str_starts_with($d, '0044')) {
        $d = '0' . substr($d, 4);
    } elseif (str_starts_with($d, '44') && strlen($d) === 12) {
        $d = '0' . substr($d, 2);
    }
    return (bool) preg_match('/^0[1237]\d{8,9}$/', $d);
}

/** Camp CRM customers the camp copy must never bring back (deleted as spam). */
function campspam_skip_table(): void
{
    static $ready = false;
    if (!$ready) {
        Db::run('CREATE TABLE IF NOT EXISTS camp_spam_skip (legacy_id INT UNSIGNED NOT NULL PRIMARY KEY, added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
        $ready = true;
    }
}

/**
 * Should the camp copy create an Ops family for this Camp CRM customer? Only real customers: anyone with a camp
 * booking or a payment, or (no history) someone who left a UK phone number. Never anyone deleted as spam.
 */
function campspam_should_import(PDO $db, array $c): bool
{
    static $active = null, $skip = null;
    if ($active === null) {
        $active = [];
        foreach ($db->query('SELECT DISTINCT p.guardian FROM camps_bookings b JOIN players p ON p.idx = b.player')->fetchAll(PDO::FETCH_COLUMN) as $g) {
            $active[(int) $g] = true;
        }
        foreach ($db->query('SELECT DISTINCT customer FROM ledger')->fetchAll(PDO::FETCH_COLUMN) as $g) {
            $active[(int) $g] = true;
        }
        campspam_skip_table();
        $skip = array_flip(array_map('intval', array_column(Db::all('SELECT legacy_id FROM camp_spam_skip'), 'legacy_id')));
    }
    $id = (int) $c['idx'];
    if (isset($skip[$id])) {
        return false;
    }
    if (isset($active[$id])) {
        return true;
    }
    return campspam_uk_phone($c['mobile'] ?? '') || campspam_uk_phone($c['mobile2'] ?? '') || campspam_uk_phone($c['telephone'] ?? '');
}

/** POST /admin/camp-spam — delete up to 200 spam families (no camp history, nothing else on them, no UK phone). */
function admin_camp_spam_run(): void
{
    Auth::requireAdmin();
    @set_time_limit(170);
    campspam_skip_table();
    $rows = array_values(array_filter(campspam_candidates(), fn($r) => !campspam_uk_phone($r['phone'])));
    $done = 0;
    $skipped = [];
    foreach (array_slice($rows, 0, 200) as $r) {
        $legacy = array_column(Db::all('SELECT legacy_id FROM camp_customer_map WHERE family_id = ?', [(int) $r['id']]), 'legacy_id');
        $why = family_delete_hard((int) $r['id']);
        if ($why === null) {
            foreach ($legacy as $l) {
                Db::run('INSERT IGNORE INTO camp_spam_skip (legacy_id) VALUES (?)', [(int) $l]);
            }
            $done++;
        } else {
            $skipped[] = $r['id'] . ': ' . $why;
        }
    }
    audit('camp_spam_deleted', null, null, ['deleted' => $done, 'skipped' => count($skipped)]);
    api_json(['ok' => true, 'deleted' => $done, 'left' => max(0, count($rows) - $done - count($skipped)), 'skipped' => $skipped]);
}
