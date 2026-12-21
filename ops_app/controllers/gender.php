<?php
declare(strict_types=1);

/*
 * Boys and girls (2 Nov 2026). Parents aren't asked, so Ops guesses from each child's first name
 * (a name list built from public name dictionaries and checked by hand). Staff can change any child,
 * and a staff choice is never overwritten.
 * children.gender: 'M', 'F' or NULL (not sure). children.gender_src: 'guess', 'class' (in a girls' class) or 'staff'.
 */

function gender_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        $ok = (bool) Db::value("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'children' AND COLUMN_NAME = 'gender'");
    }
    return $ok;
}

function gender_label(?string $g): string
{
    return $g === 'F' ? 'Girl' : ($g === 'M' ? 'Boy' : 'Not sure');
}

/** Guess children who haven't been set yet (at most once an hour). Staff choices are never changed. */
function gender_fill(bool $force = false): void
{
    if (!gender_ready()) {
        return;
    }
    $last = (string) (Db::value("SELECT v FROM settings WHERE k = 'gender_fill_at'") ?: '');
    if (!$force && $last !== '' && strtotime($last) > time() - 3600) {
        return;
    }
    if ($last === '') {
        Db::run("INSERT INTO settings (k, v) VALUES ('gender_fill_at', ?)", [date('Y-m-d H:i:s')]);
    } else {
        Db::run("UPDATE settings SET v = ? WHERE k = 'gender_fill_at'", [date('Y-m-d H:i:s')]);
    }
    Db::run("UPDATE children c JOIN name_genders n ON n.name = LOWER(TRIM(c.first_name)) SET c.gender = n.g, c.gender_src = 'guess' WHERE c.gender_src IS NULL");
    Db::run("UPDATE children c JOIN name_genders n ON n.name = LOWER(SUBSTRING_INDEX(TRIM(c.first_name), ' ', 1)) SET c.gender = n.g, c.gender_src = 'guess' WHERE c.gender_src IS NULL");
    // Anyone in a girls' class (e.g. Horsforth Girls) is a girl
    Db::run("UPDATE children c JOIN enrolments e ON e.child_id = c.id JOIN programmes p ON p.id = e.programme_id
             SET c.gender = 'F', c.gender_src = 'class' WHERE p.name LIKE '%girls%' AND (c.gender_src IS NULL OR c.gender_src = 'guess')");
}

/** POST /children/{id}/gender */
function children_gender_set(int $id): void
{
    Auth::require();
    $c = Db::one('SELECT id, first_name, gender FROM children WHERE id = ?', [$id]) ?? not_found();
    $g = (string) input('g', '');
    $g = in_array($g, ['M', 'F'], true) ? $g : null;
    Db::run("UPDATE children SET gender = ?, gender_src = 'staff' WHERE id = ?", [$g, $id]);
    audit('child_gender', 'child', $id, ['from' => $c['gender'], 'to' => $g]);
    $back = (string) input('back', '');
    if (!preg_match('#^/[A-Za-z0-9/_?=&.-]*$#', $back)) {
        $back = "/children/$id";
    }
    flash(trim((string) $c['first_name']) . ' set to ' . strtolower(gender_label($g)) . '.');
    redirect($back);
}

/** GET /classes/genders — check the guesses for children in live classes. */
function classes_genders(): void
{
    Auth::require();
    gender_fill();
    $show = (string) input('show', 'unsure');
    if (!in_array($show, ['unsure', 'F', 'M'], true)) {
        $show = 'unsure';
    }
    $rows = Db::all(
        "SELECT c.id, c.first_name, c.last_name, c.date_of_birth, c.gender, c.gender_src, c.family_id, f.name AS family,
                GROUP_CONCAT(DISTINCT p.name ORDER BY p.name SEPARATOR ' | ') AS classes
         FROM children c
         JOIN enrolments e ON e.child_id = c.id AND e.status = 'active'
         JOIN programmes p ON p.id = e.programme_id AND p.status = 'live' AND p.type = 'class'
         LEFT JOIN families f ON f.id = c.family_id
         GROUP BY c.id, c.first_name, c.last_name, c.date_of_birth, c.gender, c.gender_src, c.family_id, f.name
         ORDER BY c.first_name, c.last_name"
    );
    $counts = ['unsure' => 0, 'F' => 0, 'M' => 0];
    foreach ($rows as $r) {
        $counts[$r['gender'] ?? 'unsure']++;
    }
    $list = array_values(array_filter($rows, fn($r) => ($r['gender'] ?? 'unsure') === $show));
    render('classes/genders', compact('list', 'counts', 'show') + ['title' => 'Boys and girls']);
}
