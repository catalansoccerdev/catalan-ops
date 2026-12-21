<?php
declare(strict_types=1);

/*
 * Medal winners (20 Oct 2026). Coaches tick "Medal" next to a child on the class register;
 * the medal is dated with that register's date. Shown on the register, the class page and the family's Comms record.
 */

function medals_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS medals (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        child_id INT UNSIGNED NOT NULL,
        programme_id INT UNSIGNED NOT NULL,
        session_date DATE NOT NULL,
        awarded_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_medal (child_id, programme_id, session_date),
        INDEX idx_medal_prog (programme_id, session_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Child ids with a medal on this class's register for this date. */
function medals_for_session(int $programmeId, string $date): array
{
    medals_table();
    return array_map('intval', array_column(
        Db::all('SELECT child_id FROM medals WHERE programme_id = ? AND session_date = ?', [$programmeId, $date]),
        'child_id'
    ));
}

/** Every medal in a class: [child id => ['n' => count, 'dates' => [dates newest first]]] */
function medals_for_class(int $programmeId): array
{
    medals_table();
    $out = [];
    foreach (Db::all('SELECT child_id, session_date FROM medals WHERE programme_id = ? ORDER BY session_date DESC', [$programmeId]) as $m) {
        $cid = (int) $m['child_id'];
        $out[$cid]['n'] = ($out[$cid]['n'] ?? 0) + 1;
        $out[$cid]['dates'][] = $m['session_date'];
    }
    return $out;
}

/** Medal winners in a class, newest first, with names. */
function medals_list(int $programmeId): array
{
    medals_table();
    return Db::all(
        "SELECT m.session_date, m.created_at, c.id AS child_id, c.first_name, c.last_name, c.family_id, u.name AS awarded_by
         FROM medals m JOIN children c ON c.id = m.child_id LEFT JOIN users u ON u.id = m.awarded_by
         WHERE m.programme_id = ? ORDER BY m.session_date DESC, c.first_name",
        [$programmeId]
    );
}

/** Save the ticks for one register. Returns the number of new medals. */
function medals_save(int $programmeId, string $date, array $childIds): int
{
    // Medals only in the first and last week of term: other weeks leave existing medals alone and add none.
    $prog = Db::one('SELECT * FROM programmes WHERE id = ?', [$programmeId]);
    if ($prog && !medals_allowed($prog, $date)) {
        return 0;
    }
    $childIds = array_values(array_unique(array_map('intval', $childIds)));
    $before = medals_for_session($programmeId, $date);
    $removed = array_diff($before, $childIds);
    if ($removed) {
        Db::run(
            'DELETE FROM medals WHERE programme_id = ? AND session_date = ? AND child_id IN (' . implode(',', $removed) . ')',
            [$programmeId, $date]
        );
    }
    $class = (string) Db::value('SELECT name FROM programmes WHERE id = ?', [$programmeId]);
    $new = 0;
    foreach (array_diff($childIds, $before) as $cid) {
        Db::run('INSERT IGNORE INTO medals (child_id, programme_id, session_date, awarded_by) VALUES (?, ?, ?, ?)', [$cid, $programmeId, $date, Auth::id()]);
        $c = Db::one('SELECT first_name, family_id FROM children WHERE id = ?', [$cid]);
        if ($c && $c['family_id']) {
            Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $c['family_id'], 'user_id' => Auth::id(),
                'body' => 'MEDAL: ' . $c['first_name'] . ' won a medal in ' . $class . ' on ' . fdate($date) . '.']);
        }
        $new++;
    }
    return $new;
}

/* ---------- Medal weeks (2 Nov 2026): medals can only be given in the first and last week of term ---------- */

/** First and last dates the class runs this term, skipping closed days and registers marked "didn't run". */
function medal_term_weeks(array $p): array
{
    static $cache = [];
    $id = (int) $p['id'];
    if (isset($cache[$id])) {
        return $cache[$id];
    }
    $out = ['first' => null, 'last' => null];
    $day = trim((string) ($p['day_of_week'] ?? ''));
    if (!empty($p['starts_on']) && !empty($p['ends_on']) && $day !== '') {
        $d = strtotime((string) $p['starts_on']);
        $end = strtotime((string) $p['ends_on']);
        while ($d <= $end && strcasecmp(date('l', $d), $day) !== 0) {
            $d = strtotime('+1 day', $d);
        }
        $off = array_flip(array_column(Db::all('SELECT session_date FROM sessions WHERE programme_id = ? AND no_session = 1', [$id]), 'session_date'));
        $runs = [];
        for (; $d <= $end; $d = strtotime('+7 days', $d)) {
            $ds = date('Y-m-d', $d);
            if ((function_exists('class_closed') && class_closed($ds)) || isset($off[$ds])) {
                continue;
            }
            $runs[] = $ds;
        }
        if ($runs) {
            $out = ['first' => $runs[0], 'last' => $runs[count($runs) - 1]];
            // The first register actually taken this term counts as week 1 (term dates can start before the class does)
            $real = Db::value('SELECT MIN(session_date) FROM sessions WHERE programme_id = ? AND no_session = 0 AND session_date BETWEEN ? AND ?', [$id, $p['starts_on'], $p['ends_on']]);
            if ($real && $real < $out['last']) {
                $out['first'] = (string) $real;
            }
        }
    }
    return $cache[$id] = $out;
}

/** Can medals be ticked on this class's register for this date? (Classes without term dates aren't restricted.) */
function medals_allowed(array $p, string $date): bool
{
    $w = medal_term_weeks($p);
    return !$w['first'] || $date === $w['first'] || $date === $w['last'];
}

/** "Medals open on Tue 8 Sep (first week) and Tue 15 Dec (last week)." */
function medals_rule_text(array $p): string
{
    $w = medal_term_weeks($p);
    return $w['first'] ? 'Medals can only be given in the first week (' . fdate($w['first'], 'D j M') . ') and last week (' . fdate($w['last'], 'D j M') . ') of term.' : '';
}
