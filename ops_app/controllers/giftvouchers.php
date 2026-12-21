<?php
declare(strict_types=1);

/*
 * Gift vouchers (10 Nov 2026): free camp day vouchers, each with its own code (e.g. CAT-WTBW-JV).
 * Camps > Gift vouchers lists them. Using one marks a child's booked camp day as a free day
 * (camp_bookings.free_gift, so the day costs nothing; Early KO / Extra Time are still charged)
 * and locks the code so it can't be used again.
 * Not the same as camp_vouchers, which holds prepaid day bundles copied from the old Camp CRM.
 */

const GV_ALPHABET = 'ABCDEFGHJKMNPQRTUVWXY346789'; // no 0/O, 1/I/L, 2/Z, 5/S
const GV_STATES = ['unused' => 'Not used', 'redeemed' => 'Used', 'expired' => 'Expired', 'void' => 'Cancelled'];

function gv_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS gift_vouchers (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(20) NOT NULL,
        batch VARCHAR(80) NOT NULL DEFAULT '',
        number SMALLINT UNSIGNED NULL,
        expires_on DATE NULL,
        given_to VARCHAR(160) NULL,
        given_on DATE NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'unused',
        booking_id INT UNSIGNED NULL,
        family_id INT UNSIGNED NULL,
        child_id INT UNSIGNED NULL,
        redeemed_day DATE NULL,
        redeemed_at DATETIME NULL,
        redeemed_by INT UNSIGNED NULL,
        notes VARCHAR(500) NULL,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY code (code),
        KEY status (status),
        KEY booking (booking_id),
        KEY family (family_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!(int) Db::value('SELECT COUNT(*) FROM gift_vouchers')) {
        // The first 10 printed vouchers (red and yellow PDF, 10 Nov 2026), so their codes work here
        $first = ['CAT-WTBW-JV', 'CAT-7MCF-K4', 'CAT-XE6F-J9', 'CAT-D8VD-GU', 'CAT-REQ9-7G',
                  'CAT-N9EY-3W', 'CAT-Q69B-GU', 'CAT-G67M-UC', 'CAT-9FDD-YY', 'CAT-Y3BB-6R'];
        foreach ($first as $i => $code) {
            Db::run('INSERT IGNORE INTO gift_vouchers (code, batch, number, expires_on) VALUES (?, ?, ?, ?)',
                [$code, 'First batch (Nov 2026)', $i + 1, '2027-11-30']);
        }
    }
    $ready = true;
}

/** Tidy a typed code: "cat wtbw jv", "WTBWJV" and "CAT-WTBW-JV" all become CAT-WTBW-JV. */
function gv_norm(string $code): string
{
    $c = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    if (strlen($c) === 6) {
        $c = 'CAT' . $c;
    }
    if (strlen($c) === 9 && str_starts_with($c, 'CAT')) {
        return 'CAT-' . substr($c, 3, 4) . '-' . substr($c, 7, 2);
    }
    return $c;
}

function gv_new_code(): string
{
    $n = strlen(GV_ALPHABET);
    for ($try = 0; $try < 50; $try++) {
        $c = 'CAT-';
        for ($i = 0; $i < 6; $i++) {
            if ($i === 4) {
                $c .= '-';
            }
            $c .= GV_ALPHABET[random_int(0, $n - 1)];
        }
        if (!Db::value('SELECT 1 FROM gift_vouchers WHERE code = ?', [$c])) {
            return $c;
        }
    }
    throw new RuntimeException('Could not make a unique voucher code');
}

/** unused, redeemed, expired or void. */
function gv_state(array $v): string
{
    if ($v['status'] === 'void' || $v['status'] === 'redeemed') {
        return $v['status'];
    }
    if (!empty($v['expires_on']) && $v['expires_on'] < date('Y-m-d')) {
        return 'expired';
    }
    return 'unused';
}

function gv_badge(string $state): string
{
    $class = ['unused' => 'good', 'redeemed' => 'neutral', 'expired' => 'warn', 'void' => 'bad'][$state] ?? 'neutral';
    return '<span class="badge ' . $class . '">' . e(GV_STATES[$state] ?? $state) . '</span>';
}

function gv_valid_date(string $d): bool
{
    $t = DateTime::createFromFormat('Y-m-d', $d);
    return $t !== false && $t->format('Y-m-d') === $d;
}

/** A date for display, or '' when there isn't one. */
function gv_date(?string $d, string $format = 'j M Y'): string
{
    return $d ? date($format, strtotime($d)) : '';
}

function gv_link(string $path, array $params = []): string
{
    $params = array_filter($params, fn ($v) => $v !== '' && $v !== null);
    return $path . ($params ? '?' . http_build_query($params) : '');
}

/** A booked day a voucher can't go on, and why (or null when it can). */
function gv_booking_problem(array $b): ?string
{
    if ((int) $b['cancelled']) {
        return 'Cancelled';
    }
    if ((int) $b['free_gift']) {
        return 'Already a free day';
    }
    if (!empty($b['legacy_id']) && (float) $b['paid'] > 0.004) {
        return 'Paid in the old Camp CRM';
    }
    return null;
}

const GV_SELECT = 'SELECT v.*, c.first_name, c.last_name, f.name AS family_name, u.name AS redeemed_by_name
    FROM gift_vouchers v
    LEFT JOIN children c ON c.id = v.child_id
    LEFT JOIN families f ON f.id = v.family_id
    LEFT JOIN users u ON u.id = v.redeemed_by';

function gv_or_404(int $id): array
{
    return Db::one(GV_SELECT . ' WHERE v.id = ?', [$id]) ?? not_found();
}

/** GET /camps/vouchers */
function gift_vouchers_index(): void
{
    Auth::require();
    gv_table();
    $state = (string) input('state', '');
    if (!isset(GV_STATES[$state])) {
        $state = '';
    }
    $batch = trim((string) input('batch', ''));
    $q = trim((string) input('q', ''));
    $today = date('Y-m-d');

    $base = [];
    $p = [];
    if ($batch !== '') {
        $base[] = 'v.batch = ?';
        $p[] = $batch;
    }
    if ($q !== '') {
        $like = '%' . $q . '%';
        $base[] = "(v.code LIKE ? OR v.code = ? OR v.given_to LIKE ? OR v.notes LIKE ? OR CONCAT(c.first_name, ' ', c.last_name) LIKE ? OR f.name LIKE ?)";
        array_push($p, $like, gv_norm($q), $like, $like, $like, $like);
    }
    $join = ' FROM gift_vouchers v LEFT JOIN children c ON c.id = v.child_id LEFT JOIN families f ON f.id = v.family_id';
    $whereBase = $base ? ' WHERE ' . implode(' AND ', $base) : '';
    $counts = Db::one(
        "SELECT COUNT(*) AS total,
            SUM(v.status = 'unused' AND (v.expires_on IS NULL OR v.expires_on >= ?)) AS unused,
            SUM(v.status = 'redeemed') AS redeemed,
            SUM(v.status = 'unused' AND v.expires_on < ?) AS expired,
            SUM(v.status = 'void') AS void" . $join . $whereBase,
        array_merge([$today, $today], $p)
    ) ?? [];

    $where = $base;
    $wp = $p;
    if ($state === 'unused') {
        $where[] = "v.status = 'unused' AND (v.expires_on IS NULL OR v.expires_on >= ?)";
        $wp[] = $today;
    } elseif ($state === 'expired') {
        $where[] = "v.status = 'unused' AND v.expires_on < ?";
        $wp[] = $today;
    } elseif ($state !== '') {
        $where[] = 'v.status = ?';
        $wp[] = $state;
    }
    $rows = Db::all(
        GV_SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY v.id DESC LIMIT 500',
        $wp
    );
    // Show each batch in voucher-number order, newest batch first
    $batchOrder = [];
    foreach ($rows as $r) {
        $batchOrder[$r['batch']] ??= count($batchOrder);
    }
    usort($rows, fn ($a, $b) => [$batchOrder[$a['batch']], (int) $a['number'], (int) $a['id']] <=> [$batchOrder[$b['batch']], (int) $b['number'], (int) $b['id']]);

    $batches = Db::all('SELECT batch, COUNT(*) AS n FROM gift_vouchers GROUP BY batch ORDER BY MAX(id) DESC');
    render('camps/vouchers_index', compact('rows', 'counts', 'state', 'batch', 'q', 'batches') + ['title' => 'Gift vouchers']);
}

/** GET /camps/vouchers/redeem — check a code, then find the child's booked day to use it on. */
function gift_vouchers_redeem(): void
{
    Auth::require();
    gv_table();
    $raw = trim((string) input('code', ''));
    $code = $raw === '' ? '' : gv_norm($raw);
    $v = $code !== '' ? Db::one(GV_SELECT . ' WHERE v.code = ?', [$code]) : null;
    $q = trim((string) input('q', ''));
    $bookings = [];
    if ($v && gv_state($v) === 'unused' && mb_strlen($q) >= 2) {
        $like = '%' . $q . '%';
        $bookings = Db::all(
            "SELECT b.id, b.day, b.paid, b.free_gift, b.cancelled, b.legacy_id, b.addon_am, b.addon_pm,
                c.id AS child_id, c.first_name, c.last_name, f.id AS family_id, f.name AS family_name
             FROM camp_bookings b
             JOIN children c ON c.id = b.child_id
             LEFT JOIN families f ON f.id = b.family_id
             WHERE b.cancelled = 0 AND b.day >= ?
               AND (CONCAT(c.first_name, ' ', c.last_name) LIKE ? OR c.last_name LIKE ? OR f.name LIKE ?)
             ORDER BY b.day, c.last_name, c.first_name
             LIMIT 60",
            [date('Y-m-d', strtotime('-14 days')), $like, $like, $like]
        );
    }
    render('camps/vouchers_redeem', compact('raw', 'code', 'v', 'q', 'bookings') + ['title' => 'Use a voucher']);
}

/** POST /camps/vouchers/{id}/redeem — use the voucher on one booked camp day. */
function gift_vouchers_redeem_save(int $id): void
{
    Auth::require();
    gv_table();
    $v = gv_or_404($id);
    $back = gv_link('/camps/vouchers/redeem', ['code' => $v['code']]);
    $bookingId = (int) input('booking_id', 0);

    $pdo = Db::pdo();
    $pdo->beginTransaction();
    // Lock the voucher so two people can't use the same code at the same moment
    $v = Db::one('SELECT * FROM gift_vouchers WHERE id = ? FOR UPDATE', [$id]);
    $state = $v ? gv_state($v) : 'void';
    if ($state !== 'unused') {
        $pdo->rollBack();
        flash('This voucher can’t be used: it’s ' . strtolower(GV_STATES[$state]) . '.', 'bad');
        redirect($back);
    }
    $b = Db::one('SELECT * FROM camp_bookings WHERE id = ? FOR UPDATE', [$bookingId]);
    $problem = $b ? gv_booking_problem($b) : 'Not found';
    if ($problem !== null) {
        $pdo->rollBack();
        flash('That day can’t take the voucher (' . strtolower($problem) . '). Pick another booked day.', 'bad');
        redirect($back);
    }
    Db::run('UPDATE camp_bookings SET free_gift = 1, updated_at = NOW() WHERE id = ?', [$bookingId]);
    Db::run(
        "UPDATE gift_vouchers SET status = 'redeemed', booking_id = ?, family_id = ?, child_id = ?, redeemed_day = ?,
            redeemed_at = NOW(), redeemed_by = ? WHERE id = ?",
        [$bookingId, $b['family_id'], $b['child_id'], $b['day'], Auth::id(), $id]
    );
    $pdo->commit();

    audit('gift_voucher_used', 'child', (int) $b['child_id'], ['voucher' => $v['code'], 'booking' => $bookingId]);
    $msg = 'Voucher ' . $v['code'] . ' used. ' . gv_date($b['day'], 'D j M') . ' is now a free day.';
    if ((float) $b['paid'] > 0.004) {
        $msg .= ' That day was already paid (' . money((float) $b['paid']) . '), so add it to their camp account or refund it.';
    }
    flash($msg);
    redirect('/camps/vouchers/' . $id);
}

/** GET /camps/vouchers/{id} */
function gift_vouchers_show(int $id): void
{
    Auth::require();
    gv_table();
    $v = Db::one(
        'SELECT v.*, c.first_name, c.last_name, f.name AS family_name, u.name AS redeemed_by_name, cu.name AS created_by_name
         FROM gift_vouchers v
         LEFT JOIN children c ON c.id = v.child_id
         LEFT JOIN families f ON f.id = v.family_id
         LEFT JOIN users u ON u.id = v.redeemed_by
         LEFT JOIN users cu ON cu.id = v.created_by
         WHERE v.id = ?',
        [$id]
    ) ?? not_found();
    render('camps/vouchers_show', ['v' => $v, 'state' => gv_state($v), 'title' => 'Voucher ' . $v['code']]);
}

/** POST /camps/vouchers/{id} — who it was given to, when, notes (and the expiry date, for admins). */
function gift_vouchers_update(int $id): void
{
    Auth::require();
    gv_table();
    $v = gv_or_404($id);
    $givenOn = (string) input('given_on', '');
    Db::run('UPDATE gift_vouchers SET given_to = ?, given_on = ?, notes = ? WHERE id = ?', [
        mb_substr(trim((string) input('given_to', '')), 0, 160) ?: null,
        gv_valid_date($givenOn) ? $givenOn : null,
        mb_substr(trim((string) input('notes', '')), 0, 500) ?: null,
        $id,
    ]);
    $expires = (string) input('expires_on', '');
    if (Auth::isAdmin() && gv_valid_date($expires) && $expires !== (string) $v['expires_on']) {
        Db::run('UPDATE gift_vouchers SET expires_on = ? WHERE id = ?', [$expires, $id]);
        audit('gift_voucher_expiry', null, null, ['voucher' => $v['code'], 'expires_on' => $expires]);
    }
    flash('Saved.');
    redirect('/camps/vouchers/' . $id);
}

/** POST /camps/vouchers/{id}/undo — admin: put a used voucher back (e.g. used on the wrong day). */
function gift_vouchers_undo(int $id): void
{
    Auth::requireAdmin();
    gv_table();
    $v = gv_or_404($id);
    if ($v['status'] !== 'redeemed') {
        flash('That voucher hasn’t been used.', 'bad');
        redirect('/camps/vouchers/' . $id);
    }
    if ($v['booking_id']) {
        Db::run('UPDATE camp_bookings SET free_gift = 0, updated_at = NOW() WHERE id = ? AND free_gift = 1', [$v['booking_id']]);
    }
    Db::run(
        "UPDATE gift_vouchers SET status = 'unused', booking_id = NULL, family_id = NULL, child_id = NULL,
            redeemed_day = NULL, redeemed_at = NULL, redeemed_by = NULL WHERE id = ?",
        [$id]
    );
    audit('gift_voucher_put_back', 'child', $v['child_id'] ? (int) $v['child_id'] : null, ['voucher' => $v['code'], 'booking' => $v['booking_id']]);
    flash('Voucher put back. The camp day it was used on is charged again, and the code can be used.');
    redirect('/camps/vouchers/' . $id);
}

/** POST /camps/vouchers/{id}/cancel — admin: cancel an unused voucher (lost, or given out by mistake), or bring it back. */
function gift_vouchers_cancel(int $id): void
{
    Auth::requireAdmin();
    gv_table();
    $v = gv_or_404($id);
    if ($v['status'] === 'redeemed') {
        flash('That voucher has been used. Put it back first if it was a mistake.', 'bad');
        redirect('/camps/vouchers/' . $id);
    }
    $to = $v['status'] === 'void' ? 'unused' : 'void';
    Db::run('UPDATE gift_vouchers SET status = ? WHERE id = ?', [$to, $id]);
    audit($to === 'void' ? 'gift_voucher_cancelled' : 'gift_voucher_restored', null, null, ['voucher' => $v['code']]);
    flash($to === 'void' ? 'Voucher cancelled. Its code won’t work now.' : 'Voucher restored. Its code works again.');
    redirect('/camps/vouchers/' . $id);
}

/** POST /camps/vouchers/batch — admin: make a batch of new codes. */
function gift_vouchers_batch(): void
{
    Auth::requireAdmin();
    gv_table();
    $n = (int) input('count', 0);
    $label = mb_substr(trim((string) input('batch', '')), 0, 80);
    $expires = (string) input('expires_on', '');
    if ($n < 1 || $n > 200 || $label === '' || !gv_valid_date($expires)) {
        flash('Enter how many (1 to 200), a name for the batch and an expiry date.', 'bad');
        redirect('/camps/vouchers');
    }
    if (Db::value('SELECT 1 FROM gift_vouchers WHERE batch = ?', [$label])) {
        flash('There’s already a batch called “' . $label . '”. Give this one a different name.', 'bad');
        redirect('/camps/vouchers');
    }
    for ($i = 1; $i <= $n; $i++) {
        Db::insert('gift_vouchers', [
            'code' => gv_new_code(), 'batch' => $label, 'number' => $i,
            'expires_on' => $expires, 'created_by' => Auth::id(),
        ]);
    }
    audit('gift_vouchers_made', null, null, ['batch' => $label, 'count' => $n]);
    flash("$n new voucher code" . ($n === 1 ? '' : 's') . ' made. Download them to have the vouchers printed.');
    redirect(gv_link('/camps/vouchers', ['batch' => $label]));
}

/** GET /camps/vouchers/export — codes as a CSV, e.g. to print the vouchers. */
function gift_vouchers_export(): void
{
    Auth::require();
    gv_table();
    $batch = trim((string) input('batch', ''));
    $rows = Db::all(
        'SELECT number, code, batch, expires_on, status, given_to FROM gift_vouchers'
        . ($batch !== '' ? ' WHERE batch = ?' : '') . ' ORDER BY batch, number, id',
        $batch !== '' ? [$batch] : []
    );
    $name = 'gift-vouchers' . ($batch !== '' ? '-' . trim((string) preg_replace('/[^a-z0-9]+/i', '-', strtolower($batch)), '-') : '');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['No.', 'Code', 'Batch', 'Expires', 'Status', 'Given to']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['number'] !== null ? sprintf('%03d', (int) $r['number']) : '', $r['code'], $r['batch'],
            $r['expires_on'], GV_STATES[gv_state($r)] ?? $r['status'], $r['given_to'],
        ]);
    }
    fclose($out);
    exit;
}
