<?php
/**
 * One-off payments in the parent account (21 Dec 2026, Matt): 1-1s and other one-off invoices are paid in the parent
 * account by card (Stripe) instead of chasing payment links on WhatsApp.
 *
 * Matt's rule: "anything that's a one-off payment should be on the parent portal. But if it's something where a direct
 * debit's going to be taken, we don't want them being able to make payments on that because it'll cause confusion and
 * overpayments." So a class (term) invoice is never payable here, unless staff have set that invoice to be paid by card
 * and the family isn't on Direct Debit or a recurring card plan.
 * Only invoices made in Ops count (not ones carried over from 6B), so old debts never pop up without staff knowing.
 *
 * Shared by the parent account (main site, PHP 7.4, portal/paysite.php) and Ops' Stripe webhook (PHP 8.3,
 * controllers/booking.php api_stripe, client_reference_id "pinv-<ref>"), so it only uses the PDO it is given and plain
 * PHP 7.4. Every function is ppay_*. Stripe calls go through pcamp_stripe() in camps.php (Ops' Stripe key).
 */

require_once __DIR__ . '/camps.php';

if (!function_exists('ppay_items')) {

    function ppay_ready(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $db->exec("CREATE TABLE IF NOT EXISTS portal_invoice_pays (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ref CHAR(20) NOT NULL,
            family_id INT UNSIGNED NOT NULL,
            invoice_id INT UNSIGNED NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'pending',
            stripe_session VARCHAR(120) NULL,
            payment_id INT UNSIGNED NULL,
            note VARCHAR(500) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            paid_at DATETIME NULL,
            UNIQUE KEY uq_ref (ref),
            KEY k_invoice (invoice_id, status),
            KEY k_family (family_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done = true;
    }

    /** Switch: setting portal_pay = on | test (only the Ops family ids in portal_pay_families) | off. Not set = test with nobody, so off. */
    function ppay_enabled(PDO $db, int $familyId): bool
    {
        $mode = strtolower(pcamp_setting($db, 'portal_pay', 'test'));
        if ($mode === 'on') {
            return true;
        }
        if ($mode === 'test') {
            $ids = array_map('intval', preg_split('/[^0-9]+/', pcamp_setting($db, 'portal_pay_families', '')) ?: []);
            return in_array($familyId, $ids, true);
        }
        return false;
    }

    function ppay_money(float $v): string
    {
        return '£' . number_format($v, 2);
    }

    /** The family's payment plan key (portal/pills.php), or '' if pills.php isn't loaded. */
    function ppay_plan(PDO $db, int $familyId): string
    {
        if (!function_exists('pills_plan')) {
            require_once __DIR__ . '/pills.php';
        }
        $p = pills_plan($db, $familyId);
        return (string) $p['key'];
    }

    /** Can this invoice be paid in the parent account? $inv needs: programme_type, method, legacy_id, legacy_key, status, total, paid_amount. */
    function ppay_invoice_payable(array $inv, bool $onDd, string $plan): bool
    {
        if (!empty($inv['legacy_id']) || !empty($inv['legacy_key']) || $inv['status'] === 'void' || $inv['status'] === 'paid') {
            return false;
        }
        if ((float) $inv['total'] - (float) $inv['paid_amount'] < 0.01) {
            return false;
        }
        if ((string) $inv['method'] === 'DIRECT_DEBIT') {
            return false;
        }
        if ((string) $inv['programme_type'] === 'class') {
            // A term's classes are collected by Direct Debit or the payment plan: only if staff set this invoice to card
            return (string) $inv['method'] === 'CARD' && !$onDd && $plan !== 'monthly';
        }
        return true;
    }

    /** What the family can pay now: [['invoice_id', 'title', 'detail', 'owed', 'o2o' => 1-1 row or null]]. */
    function ppay_items(PDO $db, int $familyId): array
    {
        ppay_ready($db);
        $f = pcamp_row($db, 'SELECT dd_status FROM families WHERE id = ?', [$familyId]);
        $onDd = $f && strtoupper(trim((string) $f['dd_status'])) === 'DD';
        $plan = ppay_plan($db, $familyId);
        $rows = pcamp_rows($db,
            "SELECT i.id, i.total, i.paid_amount, i.status, i.method, i.legacy_id, i.legacy_key, i.description, i.issued_on, i.programme_id,
                    p.type AS programme_type, p.name AS programme
             FROM invoices i LEFT JOIN programmes p ON p.id = i.programme_id
             WHERE i.family_id = ? AND i.status IN ('not_paid', 'part_paid') AND i.total > i.paid_amount + 0.009
             ORDER BY i.issued_on, i.id", [$familyId]);
        $out = [];
        foreach ($rows as $inv) {
            if (!ppay_invoice_payable($inv, $onDd, $plan)) {
                continue;
            }
            $o2o = null;
            try {
                $o2o = pcamp_row($db,
                    "SELECT o.session_date, o.start_time, o.end_time, o.status, c.first_name, s.name AS coach_name
                     FROM one2one_sessions o LEFT JOIN children c ON c.id = o.child_id LEFT JOIN staff s ON s.id = o.staff_id
                     WHERE o.invoice_id = ? LIMIT 1", [(int) $inv['id']]);
            } catch (Throwable $ex) {
                $o2o = null; // no 1-1 tables yet
            }
            if ($o2o && $o2o['status'] !== 'booked') {
                continue; // a cancelled 1-1's invoice is voided by Ops; never offer it
            }
            if ($o2o) {
                $coach = trim((string) strtok((string) $o2o['coach_name'], ' '));
                $title = '1-1 session' . ($o2o['first_name'] ? ' for ' . $o2o['first_name'] : '');
                $detail = date('D j M', strtotime((string) $o2o['session_date'])) . ' at ' . ppay_time((string) $o2o['start_time']) . ($coach !== '' ? ' with ' . $coach : '');
            } else {
                $title = (string) ($inv['description'] ?: ($inv['programme'] ?: 'Invoice'));
                $detail = 'Invoice #' . (int) $inv['id'] . ($inv['issued_on'] ? ', ' . date('j M Y', strtotime((string) $inv['issued_on'])) : '');
            }
            $out[] = ['invoice_id' => (int) $inv['id'], 'title' => $title, 'detail' => $detail, 'owed' => round((float) $inv['total'] - (float) $inv['paid_amount'], 2),
                'o2o' => $o2o];
        }
        return $out;
    }

    /** "10:00" → "10am", "16:30" → "4:30pm" */
    function ppay_time(string $t): string
    {
        $ts = strtotime('2000-01-01 ' . $t);
        if (!$ts) {
            return $t;
        }
        return date('i', $ts) === '00' ? date('ga', $ts) : date('g:ia', $ts);
    }

    /** Start a card payment for one invoice: returns the Stripe Checkout address. */
    function ppay_checkout(PDO $db, int $familyId, int $invoiceId, string $email, string $site): string
    {
        ppay_ready($db);
        $item = null;
        foreach (ppay_items($db, $familyId) as $it) {
            if ($it['invoice_id'] === $invoiceId) {
                $item = $it;
            }
        }
        if (!$item) {
            throw new RuntimeException('not payable');
        }
        $ref = bin2hex(random_bytes(10));
        pcamp_exec($db, 'INSERT INTO portal_invoice_pays (ref, family_id, invoice_id, amount) VALUES (?, ?, ?, ?)', [$ref, $familyId, $invoiceId, $item['owed']]);
        $p = [
            'mode' => 'payment',
            'client_reference_id' => 'pinv-' . $ref,
            'success_url' => $site . '/account/pay/done/' . $ref . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $site . '/account/',
            'expires_at' => time() + 31 * 60,
            'metadata' => ['kind' => 'invoice', 'ref' => $ref, 'invoice_id' => (string) $invoiceId, 'family_id' => (string) $familyId],
            'payment_intent_data' => ['description' => 'Catalan Soccer invoice #' . $invoiceId, 'metadata' => ['kind' => 'invoice', 'ref' => $ref, 'invoice_id' => (string) $invoiceId]],
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'gbp', 'unit_amount' => (int) round($item['owed'] * 100),
                'product_data' => ['name' => mb_substr($item['title'] . ' (' . $item['detail'] . ')', 0, 250)]]]],
        ];
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $p['customer_email'] = $email;
        }
        $s = pcamp_stripe($db, 'POST', 'checkout/sessions', $p);
        pcamp_exec($db, 'UPDATE portal_invoice_pays SET stripe_session = ? WHERE ref = ?', [(string) $s['id'], $ref]);
        return (string) $s['url'];
    }

    function ppay_order(PDO $db, string $ref): ?array
    {
        ppay_ready($db);
        return pcamp_row($db, 'SELECT * FROM portal_invoice_pays WHERE ref = ?', [$ref]);
    }

    /**
     * A completed Checkout Session for one of ours: record the card payment on the invoice (once).
     * Called by Ops' Stripe webhook and when the parent comes back from Stripe; the second call does nothing.
     * In Ops (webhook) it uses Ops' own invoice_apply_payment_change(), which also writes the family note and keeps
     * sales in step; on the main site it does the same updates directly.
     */
    function ppay_settle_session(PDO $db, array $s): bool
    {
        $cref = (string) ($s['client_reference_id'] ?? '');
        if (strpos($cref, 'pinv-') !== 0) {
            return false;
        }
        $o = ppay_order($db, substr($cref, 5));
        if (!$o || ($s['payment_status'] ?? '') !== 'paid') {
            return false;
        }
        if ($o['status'] === 'paid') {
            return true;
        }
        $got = round(((int) ($s['amount_total'] ?? 0)) / 100, 2);
        $pi = (string) (is_array($s['payment_intent'] ?? null) ? ($s['payment_intent']['id'] ?? '') : ($s['payment_intent'] ?? ''));
        $ext = 'ST:' . ($pi !== '' ? $pi : (string) ($s['id'] ?? $o['ref']));
        $inOps = function_exists('invoice_apply_payment_change') && class_exists('Db');
        $db->beginTransaction();
        try {
            $lock = pcamp_row($db, 'SELECT * FROM portal_invoice_pays WHERE id = ? FOR UPDATE', [(int) $o['id']]);
            if (!$lock || $lock['status'] === 'paid') {
                $db->commit();
                return true;
            }
            $already = pcamp_row($db, 'SELECT id FROM invoice_payments WHERE ext_ref = ? LIMIT 1', [$ext]);
            $pid = $already ? (int) $already['id'] : 0;
            $inv = pcamp_row($db, 'SELECT * FROM invoices WHERE id = ?', [(int) $o['invoice_id']]);
            if (!$already && $inv) {
                pcamp_exec($db, "INSERT INTO invoice_payments (invoice_id, amount, paid_on, method, note, source, ext_ref) VALUES (?, ?, CURDATE(), 'CARD', ?, 'stripe', ?)",
                    [(int) $inv['id'], $got, 'Paid online in the parent account', $ext]);
                $pid = (int) $db->lastInsertId();
                if (!$inOps) {
                    $paid = round((float) $inv['paid_amount'] + $got, 2);
                    $total = (float) $inv['total'];
                    $status = $inv['status'] === 'void' ? 'void' : ($paid + 0.005 >= $total ? 'paid' : ($paid > 0 ? 'part_paid' : 'not_paid'));
                    pcamp_exec($db, 'UPDATE invoices SET paid_amount = ?, status = ?, paid_on = CURDATE(), updated_at = NOW() WHERE id = ?', [$paid, $status, (int) $inv['id']]);
                    $left = round($total - $paid, 2);
                    pcamp_note($db, (int) $o['family_id'], 'Payment recorded: ' . ppay_money($got) . ' by card on invoice #' . (int) $inv['id'] . ' (' . ($inv['description'] ?: 'Invoice')
                        . ') (Paid online in the parent account). Invoice ' . ($left <= 0.004 ? 'now paid in full' : ppay_money($left) . ' still owed') . '.');
                }
            }
            pcamp_exec($db, "UPDATE portal_invoice_pays SET status = 'paid', paid_at = NOW(), payment_id = ? WHERE id = ?", [$pid ?: null, (int) $o['id']]);
            $db->commit();
        } catch (Throwable $ex) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $ex;
        }
        if (!empty($pid) && empty($already) && $inv && $inOps) {
            invoice_apply_payment_change((int) $inv['id'], $got); // Ops: status, family note, sales tracker
        }
        if ($inv && abs($got - (float) $o['amount']) > 0.004) {
            pcamp_note($db, (int) $o['family_id'], 'Parent account payment ' . $o['ref'] . ': Stripe took ' . ppay_money($got) . ' but the invoice owed ' . ppay_money((float) $o['amount']) . ' when they started paying. Please check invoice #' . (int) $o['invoice_id'] . '.');
        }
        return true;
    }
}
