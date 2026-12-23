<?php
declare(strict_types=1);

/*
 * Ad-hoc payments for staff (29 Oct 2026): 1-1 sessions, admin days, bonuses, other.
 * Added on the staff page. They count towards the coach's pay in the wage bill, the monthly
 * coach invoice check and the coach's own My shifts total.
 */

const STAFF_EXTRA_KINDS = ['one_to_one' => '1-1 session', 'admin_day' => 'Admin day', 'camp' => 'Camp day', 'bonus' => 'Bonus', 'other' => 'Other'];

function staff_extras_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS staff_extras (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        staff_id INT UNSIGNED NOT NULL,
        paid_for DATE NOT NULL,
        kind VARCHAR(20) NOT NULL DEFAULT 'other',
        description VARCHAR(255) NULL,
        amount DECIMAL(8,2) NOT NULL,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_staff_extras (staff_id, paid_for),
        INDEX idx_staff_extras_date (paid_for)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Extra payments between two dates, for one person or everyone (newest first). */
function staff_extras_between(?int $staffId, string $from, string $to): array
{
    staff_extras_table();
    return $staffId
        ? Db::all('SELECT * FROM staff_extras WHERE staff_id = ? AND paid_for BETWEEN ? AND ? ORDER BY paid_for DESC, id DESC', [$staffId, $from, $to])
        : Db::all('SELECT x.*, s.name AS staff_name FROM staff_extras x JOIN staff s ON s.id = x.staff_id WHERE x.paid_for BETWEEN ? AND ? ORDER BY x.paid_for DESC, x.id DESC', [$from, $to]);
}

/** Totals per person between two dates: [staff_id => amount] */
function staff_extras_totals(string $from, string $to): array
{
    staff_extras_table();
    $out = [];
    foreach (Db::all('SELECT staff_id, SUM(amount) AS t FROM staff_extras WHERE paid_for BETWEEN ? AND ? GROUP BY staff_id', [$from, $to]) as $r) {
        $out[(int) $r['staff_id']] = (float) $r['t'];
    }
    return $out;
}

/** POST /staff/{id}/extras — add an ad-hoc payment. */
function staff_extra_add(int $id): void
{
    Auth::requireAdmin();
    require_staff_pay(); // 23 Dec 2026: only Ben, Matt and Shelley make or remove payments
    staff_extras_table();
    $s = staff_or_404($id);
    $date = (string) input('paid_for', date('Y-m-d'));
    $kind = (string) input('kind', 'other');
    $kind = isset(STAFF_EXTRA_KINDS[$kind]) ? $kind : 'other';
    $amount = round((float) str_replace(['£', ','], '', (string) input('amount', '')), 2);
    $desc = mb_substr(trim((string) input('description', '')), 0, 255);
    if (!valid_date($date) || $amount <= 0 || $amount > 5000) {
        flash('Enter the date and an amount (more than £0).', 'bad');
        redirect("/staff/$id#extras");
    }
    Db::insert('staff_extras', ['staff_id' => $id, 'paid_for' => $date, 'kind' => $kind, 'description' => $desc ?: null, 'amount' => $amount, 'created_by' => Auth::id()]);
    audit('staff.extra_added', 'staff', $id, ['kind' => $kind, 'amount' => $amount, 'date' => $date]);
    flash(STAFF_EXTRA_KINDS[$kind] . ' of ' . money($amount) . ' added for ' . $s['name'] . ' (' . fdate($date, 'j M') . ').');
    redirect("/staff/$id#extras");
}

/** POST /staff/{id}/extras/{eid}/remove */
function staff_extra_remove(int $id, int $eid): void
{
    Auth::requireAdmin();
    require_staff_pay();
    staff_extras_table();
    $x = Db::one('SELECT * FROM staff_extras WHERE id = ? AND staff_id = ?', [$eid, $id]);
    if ($x) {
        Db::run('DELETE FROM staff_extras WHERE id = ?', [$eid]);
        audit('staff.extra_removed', 'staff', $id, $x);
        flash('Removed the ' . strtolower(STAFF_EXTRA_KINDS[$x['kind']] ?? 'payment') . ' of ' . money((float) $x['amount']) . '.');
    }
    redirect("/staff/$id#extras");
}
