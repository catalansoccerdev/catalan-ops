<?php
declare(strict_types=1);

/**
 * Copies data from the old 6B CRM database (same table layout as the 2018/2020 backups)
 * into the Ops tables. Runs in small batches so it fits within shared-hosting time limits.
 * Safe to re-run: rows are matched on legacy_id and updated, never duplicated.
 * Staff logins and passwords are never imported.
 */
final class LegacyImporter
{
    public const STEPS = [
        'families' => 'Families and contacts',
        'children' => 'Children',
        'programmes' => 'Classes, camps and teams',
        'enrolments' => 'Enrolments',
        'registers' => 'Registers and attendance',
        'invoices' => 'Invoices',
        'invoice_lines' => 'Invoice lines',
        'tasks' => 'Dashboard tasks',
        'notes' => 'Notes',
        'calls' => 'Call log',
    ];

    private const SOURCE_TABLE = [
        'families' => 'companies', 'children' => 'individuals', 'programmes' => 'projects',
        'enrolments' => 'classes_relationships', 'registers' => 'registers', 'invoices' => 'finances',
        'invoice_lines' => 'items', 'tasks' => 'tasks', 'notes' => 'notes', 'calls' => 'recent_calls',
    ];

    private const BATCH = 400;

    private static array $categoryNames = [];
    private static array $adminNames = [];

    public static function sourceCounts(): array
    {
        $out = [];
        foreach (self::SOURCE_TABLE as $step => $table) {
            $out[$step] = (int) Db::legacy()->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        }
        return $out;
    }

    /** Process batches until about $seconds have passed. */
    public static function runBatch(int $seconds = 20): array
    {
        if (!Db::legacy()) {
            return ['error' => 'No legacy_db configured in config.php'];
        }
        $start = microtime(true);
        $log = [];
        foreach (array_keys(self::STEPS) as $step) {
            $state = self::state($step);
            while (!$state['finished'] && microtime(true) - $start < $seconds) {
                $rows = self::fetch($step, (int) $state['last_legacy_id']);
                if (!$rows) {
                    $state['finished'] = 1;
                } else {
                    $pdo = Db::pdo();
                    $pdo->beginTransaction();
                    $fn = 'import_' . $step;
                    foreach ($rows as $row) {
                        self::$fn($row);
                    }
                    $pdo->commit();
                    $state['last_legacy_id'] = (int) end($rows)['id'];
                    $state['rows_done'] += count($rows);
                }
                self::saveState($step, $state);
            }
            $log[$step] = ['done' => (int) $state['rows_done'], 'finished' => (bool) $state['finished']];
            if (!$state['finished']) {
                return ['finished' => false, 'steps' => $log];
            }
        }
        audit('legacy_import_finished');
        return ['finished' => true, 'steps' => $log];
    }

    private static function state(string $step): array
    {
        return Db::one('SELECT * FROM import_state WHERE step = ?', [$step])
            ?? ['step' => $step, 'last_legacy_id' => 0, 'rows_done' => 0, 'finished' => 0];
    }

    private static function saveState(string $step, array $s): void
    {
        Db::run(
            'INSERT INTO import_state (step, last_legacy_id, rows_done, finished, updated_at) VALUES (?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE last_legacy_id = VALUES(last_legacy_id), rows_done = VALUES(rows_done),
             finished = VALUES(finished), updated_at = NOW()',
            [$step, $s['last_legacy_id'], $s['rows_done'], $s['finished']]
        );
    }

    private static function fetch(string $step, int $afterId): array
    {
        $table = self::SOURCE_TABLE[$step];
        $stmt = Db::legacy()->prepare("SELECT * FROM `$table` WHERE id > ? ORDER BY id LIMIT " . self::BATCH);
        $stmt->execute([$afterId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ---- helpers -------------------------------------------------------------

    private static function str(mixed $v, int $max = 190): ?string
    {
        $v = trim(html_entity_decode((string) ($v ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return $v === '' || strtoupper($v) === 'NULL' ? null : mb_substr($v, 0, $max);
    }

    private static function date(mixed $v): ?string
    {
        $v = (string) ($v ?? '');
        if ($v === '' || str_starts_with($v, '0000') || strtoupper($v) === 'NULL') {
            return null;
        }
        $t = strtotime($v);
        return $t ? date('Y-m-d', $t) : null;
    }

    private static function datetime(mixed $v): ?string
    {
        $d = self::date($v);
        return $d ? date('Y-m-d H:i:s', strtotime((string) $v)) : null;
    }

    private static function idFor(string $table, mixed $legacyId): ?int
    {
        if (!$legacyId) {
            return null;
        }
        $id = Db::value("SELECT id FROM `$table` WHERE legacy_id = ?", [(int) $legacyId]);
        return $id === null ? null : (int) $id;
    }

    private static function upsert(string $table, array $data): void
    {
        $cols = array_keys($data);
        $updates = implode(',', array_map(fn($c) => "`$c` = VALUES(`$c`)", array_diff($cols, ['legacy_id'])));
        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s) ON DUPLICATE KEY UPDATE %s',
            $table,
            implode(',', array_map(fn($c) => "`$c`", $cols)),
            implode(',', array_fill(0, count($cols), '?')),
            $updates
        );
        Db::run($sql, array_values($data));
    }

    /** UK numbers stored as integers lost their leading 0 (7946… → 07946…). */
    private static function phone(mixed $v): ?string
    {
        $p = self::str($v, 40);
        if ($p === null) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $p);
        if (preg_match('/^[1-9]\d{9}$/', $digits) && $digits === $p) {
            return '0' . $digits;
        }
        return $p;
    }

    private static function categoryName(mixed $id): string
    {
        if (!self::$categoryNames) {
            foreach (Db::legacy()->query('SELECT id, name FROM categories') as $r) {
                self::$categoryNames[(string) $r['id']] = (string) $r['name'];
            }
        }
        return self::$categoryNames[(string) $id] ?? (string) $id;
    }

    private static function adminName(mixed $id): ?string
    {
        if (!self::$adminNames) {
            foreach (Db::legacy()->query('SELECT id, name FROM admin') as $r) {
                self::$adminNames[(int) $r['id']] = (string) $r['name'];
            }
        }
        return self::$adminNames[(int) $id] ?? null;
    }

    private static function weekday(string $text): ?string
    {
        foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $day) {
            if (stripos($text, $day) !== false) {
                return $day;
            }
        }
        return null;
    }

    // ---- one function per step ----------------------------------------------

    private static function import_families(array $r): void
    {
        $cat = strtolower((string) $r['category']);
        $kind = match (true) {
            str_contains($cat, 'parent') => 'parent',
            str_contains($cat, 'coach') => 'coach',
            str_contains($cat, 'supplier') => 'supplier',
            default => 'other',
        };
        link_unreffed_family((int) $r['id'], isset($r['email']) ? (string) $r['email'] : null, isset($r['phone']) ? (string) $r['phone'] : null);
        self::upsert('families', [
            'legacy_id' => (int) $r['id'],
            'kind' => $kind,
            'name' => self::str($r['company_name']) ?? ('Contact #' . $r['id']),
            'email' => self::str($r['email']),
            'email2' => self::str($r['email2'] ?? null),
            'phone' => self::phone($r['phone']),
            'phone2' => self::phone($r['phone_2'] ?? null),
            'address1' => self::str($r['address']),
            'address2' => self::str($r['address2']),
            'city' => self::str($r['city'], 120),
            'postcode' => self::str($r['zip'], 20),
            'membership_status' => self::str($r['comp_status'], 80),
            'dd_status' => self::str($r['dd'] ?? null, 20),
            'privacy_consent' => (int) ($r['privacy_consent'] ?? 0) ? 1 : 0,
            'created_at' => self::datetime($r['date_added']) ?? date('Y-m-d H:i:s'),
            'updated_at' => self::datetime($r['last_edited']),
        ]);
        if (array_key_exists('tags', $r) && ($fid = self::idFor('families', $r['id']))) {
            tags_sync_6b('family', $fid, (string) $r['tags']);
        }
    }

    private static function import_children(array $r): void
    {
        link_unreffed_child((int) $r['id'], ($lf = self::idFor('families', $r['company_id'])) ? (int) $lf : null, isset($r['first_name']) ? (string) $r['first_name'] : null);
        self::upsert('children', [
            'legacy_id' => (int) $r['id'],
            'family_id' => self::idFor('families', $r['company_id']),
            'first_name' => self::str($r['first_name'], 120) ?? '(no name)',
            'last_name' => self::str($r['last_name'], 120),
            'date_of_birth' => self::date($r['date_of_birth']),
            'status' => self::str($r['status'], 40),
            'medical_info' => self::str($r['medical_information'], 5000),
            'ability' => self::str($r['ability_level'], 120),
            'kit' => self::str($r['kit'], 120),
            'created_at' => self::datetime($r['date_added']) ?? date('Y-m-d H:i:s'),
            'updated_at' => self::datetime($r['last_edited']),
        ]);
    }

    private static function import_programmes(array $r): void
    {
        $cat = strtolower(self::categoryName($r['category']));
        $type = match ($cat) { 'class' => 'class', 'camp' => 'camp', 'team' => 'team', default => 'other' };
        $status = strtolower((string) $r['status']);
        $name = self::str($r['name'], 255) ?? ('Class #' . $r['id']);
        self::upsert('programmes', [
            'legacy_id' => (int) $r['id'],
            'name' => $name,
            'type' => $type,
            'status' => in_array($status, ['pending', 'live', 'complete'], true) ? $status : 'pending',
            'day_of_week' => self::weekday((string) $r['day_run']) ?? self::weekday($name),
            'age_band' => self::str($r['sub_category'], 60),
            'starts_on' => self::date($r['from_d']),
            'ends_on' => self::date($r['to_d']),
            'capacity' => (int) $r['max_registrars'] ?: null,
            'price' => (float) $r['value'] ?: null,
            'created_at' => self::datetime($r['date_added']) ?? date('Y-m-d H:i:s'),
            'updated_at' => self::datetime($r['last_edited']),
        ]);
    }

    private static function import_enrolments(array $r): void
    {
        $programme = self::idFor('programmes', $r['project_id']);
        $child = self::idFor('children', $r['individual_id']);
        if (!$programme || !$child) {
            return; // the class or child no longer exists in the old CRM
        }
        $family = self::idFor('families', $r['company_id'])
            ?? (Db::value('SELECT family_id FROM children WHERE id = ?', [$child]) ?: null);
        self::upsert('enrolments', [
            'legacy_id' => (int) $r['id'],
            'programme_id' => $programme,
            'child_id' => $child,
            'family_id' => $family,
            'joined_on' => self::date($r['date_added'] ?? null),
            'hero' => (int) ($r['hero'] ?? 0) ? 1 : 0,
            'flagged' => (int) ($r['rocket_on'] ?? 0) ? 1 : 0,
            'flag_reason' => self::str($r['rocket_reason'] ?? null, 120),
        ]);
    }

    private static function import_registers(array $r): void
    {
        $programme = self::idFor('programmes', $r['project_id']);
        $date = self::date($r['date']);
        if (!$programme || !$date) {
            return;
        }
        Db::run(
            'INSERT INTO sessions (legacy_id, programme_id, session_date) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE legacy_id = COALESCE(legacy_id, VALUES(legacy_id))',
            [(int) $r['id'], $programme, $date]
        );
        $sessionId = (int) Db::value('SELECT id FROM sessions WHERE programme_id = ? AND session_date = ?', [$programme, $date]);
        $marks = json_decode((string) $r['attendance_array'], true);
        if (!is_array($marks)) {
            return;
        }
        foreach ($marks as $legacyChild => $m) {
            $child = self::idFor('children', $legacyChild);
            if (!$child || !is_array($m)) {
                continue;
            }
            $att = $m['attended'] ?? null;
            Db::run(
                'INSERT INTO attendance (session_id, child_id, attended, note) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE attended = VALUES(attended), note = VALUES(note)',
                [$sessionId, $child, $att === null || $att === '' ? null : ((string) $att === '1' ? 1 : 0), self::str($m['note'] ?? null, 255)]
            );
        }
    }

    private static function import_invoices(array $r): void
    {
        $status = (string) $r['status'];
        $paid = (float) ($r['payment_1_paid'] ?? 0) + (float) ($r['payment_2_paid'] ?? 0);
        if ($status === 'paid' && $paid == 0.0) {
            $paid = (float) $r['total_value'];
        }
        self::upsert('invoices', [
            'legacy_id' => (int) $r['id'],
            'family_id' => self::idFor('families', $r['company_id']),
            'programme_id' => self::idFor('programmes', $r['project_id']),
            'enrolment_id' => self::idFor('enrolments', $r['class_relationship_id']),
            'total' => (float) $r['total_value'],
            'paid_amount' => $paid,
            'status' => in_array($status, ['paid', 'not_paid', 'part_paid'], true) ? $status : 'not_paid',
            'method' => self::str($r['payment_1_method'] ?? null, 30),
            'issued_on' => self::date($r['date']),
            'paid_on' => self::date($r['date_paid'] ?? null),
            'notes' => self::str($r['finance_notes'] ?? null, 5000),
            'created_at' => self::datetime($r['date_added']) ?? date('Y-m-d H:i:s'),
        ]);
    }

    private static function import_invoice_lines(array $r): void
    {
        $invoice = self::idFor('invoices', $r['finance_id']);
        if (!$invoice) {
            return;
        }
        self::upsert('invoice_lines', [
            'legacy_id' => (int) $r['id'],
            'invoice_id' => $invoice,
            'description' => self::str(trim($r['title'] . ' ' . $r['description']), 255) ?? 'Item',
            'quantity' => (float) $r['quantity'] ?: 1,
            'unit_price' => (float) $r['price'],
            'total' => (float) $r['total'],
        ]);
    }

    private static function import_tasks(array $r): void
    {
        $relatedType = match ((string) $r['type']) {
            'companies' => 'family', 'individuals' => 'child', 'projects' => 'programme', default => null,
        };
        $relatedTable = ['family' => 'families', 'child' => 'children', 'programme' => 'programmes'][$relatedType] ?? null;
        $done = (int) $r['archived'] === 1;
        self::upsert('tasks', [
            'legacy_id' => (int) $r['id'],
            'title' => self::str(strip_tags((string) $r['the_task']), 2000) ?? '(no description)',
            'board' => self::str($r['category'], 60) ?? 'General',
            'assignee_name' => self::adminName($r['user_id']),
            'due_on' => self::date($r['end_date']),
            'related_type' => $relatedTable ? $relatedType : null,
            'related_id' => $relatedTable ? self::idFor($relatedTable, $r['type_id']) : null,
            'done_at' => $done ? (self::datetime($r['end_date']) ?? date('Y-m-d H:i:s')) : null,
            'created_at' => self::datetime($r['start_date']) ?? date('Y-m-d H:i:s'),
        ]);
    }

    private static function import_notes(array $r): void
    {
        [$type, $table] = match ((string) $r['type']) {
            'contact', 'company' => ['family', 'families'],
            'individual' => ['child', 'children'],
            'project' => ['programme', 'programmes'],
            default => [null, null],
        };
        $related = $table ? self::idFor($table, $r['item_id']) : null;
        $body = self::str(strip_tags((string) $r['note']), 10000);
        if (!$related || !$body) {
            return;
        }
        self::upsert('notes', [
            'legacy_id' => (int) $r['id'],
            'related_type' => $type,
            'related_id' => $related,
            'body' => $body,
            'author_name' => self::adminName($r['by_id']),
            'created_at' => self::datetime($r['date']) ?? date('Y-m-d H:i:s'),
        ]);
    }

    private static function import_calls(array $r): void
    {
        $family = self::idFor('families', $r['company_id']);
        if (!$family) {
            return;
        }
        self::upsert('calls', [
            'legacy_id' => (int) $r['id'],
            'family_id' => $family,
            'outcome' => self::str($r['outcome'], 40) ?? 'Unknown',
            'notes' => self::str(trim(($r['notes'] ?? '') . ' ' . ($r['payment'] ? 'Payment: ' . $r['payment'] : '')), 5000),
            'whatsapp' => (int) ($r['whatsapp'] ?? 0) ? 1 : 0,
            'called_at' => self::datetime($r['date_called']) ?? self::datetime($r['date_added']) ?? date('Y-m-d H:i:s'),
        ]);
    }
}
