<?php
declare(strict_types=1);

/*
 * Player of the Week stars (20 Oct 2026). Coaches tick "Player of the week" next to a child on the class register;
 * the star is dated with that register's date. Shown on the register, the class page and the family's Comms record.
 */

function stars_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS stars (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        child_id INT UNSIGNED NOT NULL,
        programme_id INT UNSIGNED NOT NULL,
        session_date DATE NOT NULL,
        awarded_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_star (child_id, programme_id, session_date),
        INDEX idx_star_prog (programme_id, session_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Child ids with a star on this class's register for this date. */
function stars_for_session(int $programmeId, string $date): array
{
    stars_table();
    return array_map('intval', array_column(
        Db::all('SELECT child_id FROM stars WHERE programme_id = ? AND session_date = ?', [$programmeId, $date]),
        'child_id'
    ));
}

/** Every star in a class: [child id => ['n' => count, 'dates' => [dates newest first]]] */
function stars_for_class(int $programmeId): array
{
    stars_table();
    $out = [];
    foreach (Db::all('SELECT child_id, session_date FROM stars WHERE programme_id = ? ORDER BY session_date DESC', [$programmeId]) as $m) {
        $cid = (int) $m['child_id'];
        $out[$cid]['n'] = ($out[$cid]['n'] ?? 0) + 1;
        $out[$cid]['dates'][] = $m['session_date'];
    }
    return $out;
}

/** Star winners in a class, newest first, with names. */
function stars_list(int $programmeId): array
{
    stars_table();
    return Db::all(
        "SELECT m.session_date, m.created_at, c.id AS child_id, c.first_name, c.last_name, c.family_id, u.name AS awarded_by
         FROM stars m JOIN children c ON c.id = m.child_id LEFT JOIN users u ON u.id = m.awarded_by
         WHERE m.programme_id = ? ORDER BY m.session_date DESC, c.first_name",
        [$programmeId]
    );
}

/** Save the ticks for one register. Returns the number of new stars. */
function stars_save(int $programmeId, string $date, array $childIds): int
{
    $childIds = array_values(array_unique(array_map('intval', $childIds)));
    $before = stars_for_session($programmeId, $date);
    $removed = array_diff($before, $childIds);
    if ($removed) {
        Db::run(
            'DELETE FROM stars WHERE programme_id = ? AND session_date = ? AND child_id IN (' . implode(',', $removed) . ')',
            [$programmeId, $date]
        );
    }
    $class = (string) Db::value('SELECT name FROM programmes WHERE id = ?', [$programmeId]);
    $new = 0;
    foreach (array_diff($childIds, $before) as $cid) {
        Db::run('INSERT IGNORE INTO stars (child_id, programme_id, session_date, awarded_by) VALUES (?, ?, ?, ?)', [$cid, $programmeId, $date, Auth::id()]);
        $c = Db::one('SELECT first_name, family_id FROM children WHERE id = ?', [$cid]);
        if ($c && $c['family_id']) {
            Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $c['family_id'], 'user_id' => Auth::id(),
                'body' => 'STAR: ' . $c['first_name'] . ' was Player of the Week in ' . $class . ' on ' . fdate($date) . '.']);
        }
        $new++;
    }
    return $new;
}