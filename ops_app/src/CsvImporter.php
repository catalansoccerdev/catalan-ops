<?php
declare(strict_types=1);

/**
 * Imports CSV exports downloaded from the 6B CRM's list pages.
 * Rows are matched on the CRM's "Ref" number (stored as legacy_id), so the same
 * export can be imported again to refresh records without creating duplicates,
 * and a full database export from 6B later lines up with the same records.
 */
final class CsvImporter
{
    public const TYPES = [
        'parents' => 'Parents (Contacts → All Parents)',
        'children' => 'Children (Contacts → All Children)',
        'classes' => 'Classes (Classes → Live / Pending / Complete)',
        'invoices' => 'Invoices (Finance export, e.g. one year at a time)',
    ];

    /** @return array{type:?string, header:array, rows:array} */
    public static function read(string $path): array
    {
        $text = (string) file_get_contents($path);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $text);
        rewind($fh);
        $header = null;
        $rows = [];
        while (($r = fgetcsv($fh, null, ',', '"', '')) !== false) {
            if ($header === null) {
                // The header is the first row that has a "Ref" column
                $clean = array_map(fn($c) => trim(trim(str_replace("\u{FEFF}", '', (string) $c)), '"'), $r);
                if (in_array('Ref', $clean, true)) {
                    $header = $clean;
                }
                continue;
            }
            if (count(array_filter($r, fn($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $rows[] = $r;
        }
        fclose($fh);
        $type = null;
        if ($header && in_array('Contact Name', $header, true) && in_array('DD', $header, true)) {
            $type = 'parents';
        } elseif ($header && in_array('First Name', $header, true) && in_array('Parent Ref', $header, true)) {
            $type = 'children';
        } elseif ($header && in_array('Title', $header, true) && in_array('Registrars', $header, true)) {
            $type = 'classes';
        } elseif ($header && in_array('Outstanding', $header, true) && in_array('Payment 1', $header, true)) {
            $type = 'invoices';
        }
        return ['type' => $type, 'header' => $header ?? [], 'rows' => $rows];
    }

    /** @return array{type:string, total:int, created:int, updated:int, skipped:int} */
    public static function import(string $path): array
    {
        $data = self::read($path);
        if ($data['type'] === null) {
            throw new RuntimeException('This file doesn\'t look like a 6B CRM export I recognise yet.');
        }
        $fn = 'import_' . $data['type'];
        self::$classNames = null;
        $stats = ['type' => $data['type'], 'total' => count($data['rows']), 'created' => 0, 'updated' => 0, 'skipped' => 0];
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            foreach (array_chunk($data['rows'], 500) as $chunk) {
                foreach ($chunk as $row) {
                    $res = self::$fn(self::named($data['header'], $row));
                    $stats[$res]++;
                }
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        if ($data['type'] === 'classes') {
            $stats['enrolments_added'] = self::matchEnrolments();
        }
        if ($data['type'] === 'children' && Db::value('SELECT COUNT(*) FROM programmes WHERE legacy_id IS NOT NULL')) {
            $stats['enrolments_added'] = self::matchEnrolments();
        }
        audit('csv_import', null, null, $stats);
        return $stats;
    }

    /** Map a row to header names. Duplicate headers keep the LAST column (6B puts a junk "Status" first). */
    private static function named(array $header, array $row): array
    {
        $out = [];
        foreach ($header as $i => $name) {
            if ($name !== '') {
                $out[$name] = isset($row[$i]) ? trim((string) $row[$i]) : '';
            }
        }
        return $out;
    }

    private static function str(?string $v, int $max = 190): ?string
    {
        $v = trim(html_entity_decode((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    private static function phone(?string $v): ?string
    {
        $p = self::str($v, 40);
        if ($p === null) {
            return null;
        }
        $p = preg_replace('/\s+/', ' ', $p);
        $digits = preg_replace('/\D/', '', $p);
        if (preg_match('/^[1-9]\d{9}$/', $digits) && $digits === $p) {
            return '0' . $digits;
        }
        if (preg_match('/^44(7\d{9})$/', $digits, $m)) {
            return '0' . $m[1];
        }
        return $p;
    }

    private static function postcode(?string $v): ?string
    {
        $v = strtoupper(trim((string) $v));
        if (preg_match('/\b([A-Z]{1,2}\d[A-Z\d]?)\s*(\d[A-Z]{2})\b/', $v, $m)) {
            return $m[1] . ' ' . $m[2];
        }
        return null;
    }

    private static function datetime(?string $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '' || str_starts_with($v, '0000')) {
            return null;
        }
        $t = strtotime($v);
        return $t ? date('Y-m-d H:i:s', $t) : null;
    }

    private static function import_parents(array $r): string
    {
        $ref = (int) ($r['Ref'] ?? 0);
        if ($ref <= 0) {
            return 'skipped';
        }
        $email = self::str($r['Email'] ?? null);
        $data = [
            'kind' => 'parent',
            'name' => self::str($r['Contact Name'] ?? null) ?? ('Contact #' . $ref),
            'email' => $email && filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : $email,
            'phone' => self::phone($r['Phone'] ?? null),
            'postcode' => self::postcode($r['Postcode'] ?? null),
            'membership_status' => self::str($r['Status'] ?? null, 80),
            'dd_status' => self::str($r['DD'] ?? null, 20),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        // A family Ops already made (website form) with the same email/phone gets this ref instead of a duplicate.
        link_unreffed_family($ref, $data['email'], $data['phone']);
        $existing = Db::value('SELECT id FROM families WHERE legacy_id = ?', [$ref]);
        if ($existing) {
            $sets = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($data)));
            Db::run("UPDATE families SET $sets WHERE id = ?", [...array_values($data), $existing]);
            if (array_key_exists('Tags', $r)) {
                tags_sync_6b('family', (int) $existing, (string) $r['Tags']);
            }
            return 'updated';
        }
        $newId = Db::insert('families', $data + [
            'legacy_id' => $ref,
            'created_at' => self::datetime($r['Start Date'] ?? null) ?? date('Y-m-d H:i:s'),
        ]);
        if (array_key_exists('Tags', $r)) {
            tags_sync_6b('family', $newId, (string) $r['Tags']);
        }
        return 'created';
    }

    /** dd/mm/yyyy (6B export) or yyyy-mm-dd → Y-m-d */
    private static function ukDate(?string $v): ?string
    {
        $v = trim((string) $v);
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $v, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m) && $m[1] !== '0000' && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return "$m[1]-$m[2]-$m[3]";
        }
        return null;
    }

    private static function import_children(array $r): string
    {
        $ref = (int) ($r['Ref'] ?? 0);
        if ($ref <= 0) {
            return 'skipped';
        }
        // Link to the parent; create a basic family record if the parents export hasn't been imported yet
        $familyId = null;
        $parentRef = (int) ($r['Parent Ref'] ?? 0);
        if ($parentRef > 0) {
            $familyId = Db::value('SELECT id FROM families WHERE legacy_id = ?', [$parentRef])
                ?: link_unreffed_family($parentRef, $r['Parent Email'] ?? null, $r['Parent Phone'] ?? null);
            if (!$familyId) {
                $familyId = Db::insert('families', [
                    'legacy_id' => $parentRef,
                    'kind' => 'parent',
                    'name' => self::str($r['Parent'] ?? null) ?? ('Contact #' . $parentRef),
                    'email' => self::str($r['Parent Email'] ?? null),
                    'phone' => self::phone($r['Parent Phone'] ?? null),
                    'membership_status' => self::str($r['Status'] ?? null, 80),
                ]);
            }
        }
        $data = [
            'family_id' => $familyId ? (int) $familyId : null,
            'first_name' => self::str($r['First Name'] ?? null, 120) ?? '(no name)',
            'last_name' => self::str($r['Last Name'] ?? null, 120),
            'date_of_birth' => self::ukDate($r['Date of Birth'] ?? null),
            'ability' => self::str($r['Ability'] ?? null, 120),
            'legacy_classes' => self::str($r['Classes'] ?? null, 20000),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        link_unreffed_child($ref, $familyId ? (int) $familyId : null, $data['first_name']);
        $existing = Db::value('SELECT id FROM children WHERE legacy_id = ?', [$ref]);
        if ($existing) {
            $sets = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($data)));
            Db::run("UPDATE children SET $sets WHERE id = ?", [...array_values($data), $existing]);
            if (array_key_exists('Tags', $r)) {
                tags_sync_6b('child', (int) $existing, (string) $r['Tags']);
            }
            return 'updated';
        }
        $newId = Db::insert('children', $data + ['legacy_id' => $ref]);
        if (array_key_exists('Tags', $r)) {
            tags_sync_6b('child', $newId, (string) $r['Tags']);
        }
        return 'created';
    }

    private static function import_classes(array $r): string
    {
        $ref = (int) ($r['Ref'] ?? 0);
        $name = self::str(preg_replace('/\s+/', ' ', (string) ($r['Title'] ?? '')), 255);
        if ($ref <= 0 || $name === null) {
            return 'skipped';
        }
        $cat = strtolower((string) ($r['Category'] ?? ''));
        $type = match (true) {
            $cat === 'camp' => 'camp',
            $cat === 'team' => 'team',
            $cat === '' || $cat === 'class' => 'class',
            default => 'other',
        };
        $status = strtolower((string) ($r['Status'] ?? ''));
        $capacity = null;
        if (preg_match('#/(\d+)$#', (string) ($r['Registrars'] ?? ''), $m)) {
            $capacity = (int) $m[1] ?: null;
        }
        $price = (float) preg_replace('/[^\d.]/', '', (string) ($r['Value'] ?? '')) ?: null;
        $day = null;
        foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $d) {
            if (stripos($name, $d) !== false) {
                $day = $d;
                break;
            }
        }
        $data = [
            'name' => $name,
            'type' => $type,
            'status' => in_array($status, ['pending', 'live', 'complete'], true) ? $status : 'pending',
            'day_of_week' => $day,
            'starts_on' => self::ukDate($r['Start Date'] ?? null),
            'ends_on' => self::ukDate($r['End Date'] ?? null),
            'capacity' => $capacity,
            'price' => $price,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $existing = Db::value('SELECT id FROM programmes WHERE legacy_id = ?', [$ref]);
        if ($existing) {
            $sets = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($data)));
            Db::run("UPDATE programmes SET $sets WHERE id = ?", [...array_values($data), $existing]);
            return 'updated';
        }
        Db::insert('programmes', $data + ['legacy_id' => $ref]);
        return 'created';
    }

    /**
     * The 6B children export lists each child's classes by name, comma-separated.
     * Match those names against imported classes and create the missing enrolments.
     */
    public static function matchEnrolments(): int
    {
        $norm = fn(string $s) => mb_strtolower(trim(preg_replace('/\s+/', ' ', html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
        $classes = [];
        foreach (Db::all('SELECT id, name FROM programmes WHERE legacy_id IS NOT NULL') as $p) {
            $classes[$norm($p['name'])] = (int) $p['id'];
        }
        if (!$classes) {
            return 0;
        }
        // longest names first so "S1. ..." never steals a match from "S10. ..."
        uksort($classes, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $added = 0;
        $insert = Db::pdo()->prepare(
            "INSERT IGNORE INTO enrolments (programme_id, child_id, family_id, status) VALUES (?, ?, ?, 'active')"
        );
        foreach (Db::all('SELECT id, family_id, legacy_classes FROM children WHERE legacy_classes IS NOT NULL') as $c) {
            $list = ', ' . preg_replace('/\s*,\s*/', ', ', $norm($c['legacy_classes'])) . ', ';
            foreach ($classes as $name => $pid) {
                if (str_contains($list, ', ' . $name . ', ')) {
                    $insert->execute([$pid, $c['id'], $c['family_id']]);
                    $added += $insert->rowCount();
                    $list = str_replace(', ' . $name . ', ', ', ', $list);
                }
            }
        }
        return $added;
    }

    private static ?array $classNames = null;

    /** Find a class by its name; 6B sometimes cuts long names short in exports. */
    private static function programmeByName(?string $name): ?int
    {
        $name = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $name)));
        if ($name === '') {
            return null;
        }
        if (self::$classNames === null) {
            self::$classNames = [];
            foreach (Db::all('SELECT id, name FROM programmes') as $p) {
                self::$classNames[mb_strtolower(trim(preg_replace('/\s+/', ' ', $p['name'])))] = (int) $p['id'];
            }
        }
        if (isset(self::$classNames[$name])) {
            return self::$classNames[$name];
        }
        if (mb_strlen($name) >= 30) {
            $hits = array_filter(self::$classNames, fn($id, $n) => str_starts_with($n, $name), ARRAY_FILTER_USE_BOTH);
            if (count($hits) === 1) {
                return (int) reset($hits);
            }
        }
        return null;
    }

    private static function import_invoices(array $r): string
    {
        $ref = (int) ($r['Ref'] ?? 0);
        $parentRef = (int) ($r['Parent Ref'] ?? 0);
        if ($ref <= 0) {
            return 'skipped';
        }
        $key = $ref . '-' . ($parentRef ?: 'x' . substr(md5((string) ($r['On'] ?? '')), 0, 8));
        $money = fn($v) => round((float) preg_replace('/[^\d.\-]/', '', (string) $v), 2);
        $total = $money($r['Value'] ?? 0);
        // Every payment line 6B gives (Payment 1, Payment 2 ...), kept so the payment history shows each one.
        $lines = [];
        for ($n = 1; $n <= 12; $n++) {
            $amt = $money($r["Payment $n"] ?? 0);
            if (abs($amt) >= 0.005) {
                $lines[] = ['n' => $n, 'amount' => $amt, 'paid_on' => self::ukDate($r["Payment $n Date"] ?? null), 'method' => self::str($r["Payment $n Method"] ?? null, 30)];
            }
        }
        $paid = round(array_sum(array_column($lines, 'amount')), 2);
        $outstanding = $money($r['Outstanding'] ?? 0);
        $status = strtolower(str_replace(' ', '_', (string) ($r['Status'] ?? '')));
        if (!in_array($status, ['paid', 'not_paid', 'part_paid', 'void'], true)) {
            $status = $outstanding > 0 ? ($paid > 0 ? 'part_paid' : 'not_paid') : 'paid';
        }
        $paidDates = array_filter(array_column($lines, 'paid_on'));
        $data = [
            'family_id' => $parentRef ? (Db::value('SELECT id FROM families WHERE legacy_id = ?', [$parentRef]) ?: null) : null,
            'programme_id' => self::programmeByName($r['On'] ?? null),
            'total' => $total,
            'paid_amount' => $paid,
            'status' => $status,
            'method' => current(array_filter(array_column($lines, 'method'))) ?: null,
            'issued_on' => self::ukDate($r['Date Created'] ?? null),
            'paid_on' => $paidDates ? max($paidDates) : null,
            'notes' => self::str($r['On'] ?? null, 255),
        ];
        $existing = Db::one('SELECT id, family_id, programme_id, notes, status, paid_amount FROM invoices WHERE legacy_key = ?', [$key]);
        if ($existing) {
            $id = (int) $existing['id'];
            // Keep what's been done in Ops since the last import: payments recorded here are added on top of
            // what 6B says was paid, and a class move, a void or edited notes aren't undone.
            // An Ops payment that 6B now lists as well (same amount within a week, e.g. a Smart Debit upload or a bulk DD payment) counts once.
            $opsPaid = 0.0;
            $unmatched6b = $lines;
            foreach (Db::all('SELECT amount, paid_on FROM invoice_payments WHERE invoice_id = ?', [$id]) as $op) {
                foreach ($unmatched6b as $k => $l) {
                    if (abs((float) $l['amount'] - (float) $op['amount']) < 0.005 && $l['paid_on']
                        && abs(strtotime((string) $l['paid_on']) - strtotime((string) $op['paid_on'])) <= 7 * 86400) {
                        unset($unmatched6b[$k]);
                        continue 2;
                    }
                }
                $opsPaid += (float) $op['amount'];
            }
            if ($opsPaid > 0) {
                $data['paid_amount'] = round(min(max($total, $paid), $paid + $opsPaid), 2);
                $lastOps = Db::value('SELECT MAX(paid_on) FROM invoice_payments WHERE invoice_id = ?', [$id]);
                $data['paid_on'] = max(array_filter([$data['paid_on'], $lastOps])) ?: null;
                $data['status'] = $status === 'void' ? 'void' : invoice_status_for($total, (float) $data['paid_amount']);
            }
            if ($existing['status'] === 'void') {
                $data['status'] = 'void';
            }
            foreach (['family_id', 'programme_id', 'notes'] as $c) {
                if ($existing[$c] !== null && $existing[$c] !== '') {
                    unset($data[$c]);
                }
            }
            $sets = implode(', ', array_map(fn($c) => "$c = ?", array_keys($data)));
            Db::run("UPDATE invoices SET $sets WHERE id = ?", [...array_values($data), $id]);
            // A payment that's now come through in 6B also clears an open failed Direct Debit in Ops.
            $delta = round((float) $data['paid_amount'] - (float) $existing['paid_amount'], 2);
            if ($delta > 0 && $data['status'] !== 'void' && function_exists('dd_failures_paid')) {
                dd_failures_paid($id, $delta, (string) ($data['paid_on'] ?? date('Y-m-d')));
            }
            self::sync6bPayments($id, $lines);
            return 'updated';
        }
        $newId = (int) Db::insert('invoices', $data + ['legacy_key' => $key]);
        self::sync6bPayments($newId, $lines);
        return 'created';
    }

    /** Replace the 6B payment lines kept for an invoice with the ones in this export. */
    private static function sync6bPayments(int $invoiceId, array $lines): void
    {
        Db::run('DELETE FROM invoice_6b_payments WHERE invoice_id = ?', [$invoiceId]);
        foreach ($lines as $l) {
            Db::insert('invoice_6b_payments', ['invoice_id' => $invoiceId] + $l);
        }
    }
}
