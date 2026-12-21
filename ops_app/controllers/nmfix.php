<?php
declare(strict_types=1);

/*
 * One-off (19 Oct 2026): the 2025–26 "New Members" classes in 6B never came across in the
 * Classes upload. Add them with their 6B refs and put in the children 6B lists in them
 * (from each child's 6B class list, children.legacy_classes). Safe to run twice.
 */

const NM_CLASSES = [
    [2359, 'New Members (Jan-Mar 25)', '2024-12-02', '2024-12-02'],
    [2503, "New Members (Apr-Jul '25)", '2025-03-07', '2025-03-07'],
    [2650, 'New Members (Sep- Dec 25)', '2025-09-01', '2025-12-31'],
    [2768, 'New Members (Jan-Mar 26)', '2026-01-05', '2026-04-05'],
    [2897, 'New Members (Apr-Jul 26)', '2026-03-27', '2026-03-27'],
    [3012, 'New Members (Sept-Dec 26)', '2026-07-20', '2026-07-20'],
    [3014, 'Paid Lapse - Sep-dec26', '2026-08-18', '2026-12-31', 'live'],
];

function nm_norm(string $s): string
{
    $s = html_entity_decode(html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return mb_strtolower(trim(preg_replace('/\s+/', ' ', str_replace(['‘', '’'], "'", $s))));
}

/** Children whose 6B class list includes this class name: [child id => family id]. */
function nm_children_for(string $name): array
{
    $want = nm_norm($name);
    $key = '%' . trim(preg_replace('/[^A-Za-z0-9]+/', '%', preg_replace('/\(.*/', '', $name) ?? ''), '%') . '%';
    $out = [];
    foreach (Db::all("SELECT id, family_id, legacy_classes FROM children WHERE legacy_classes LIKE ?", [$key]) as $c) {
        foreach (explode(',', nm_norm((string) $c['legacy_classes'])) as $part) {
            if (trim($part) === $want) {
                $out[(int) $c['id']] = $c['family_id'] ? (int) $c['family_id'] : null;
                break;
            }
        }
    }
    return $out;
}

/** GET /admin/nm-classes — what would be added. POST — add it. */
function admin_nm_classes(): void
{
    Auth::requireAdmin();
    $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    $rows = [];
    $added = 0;
    $placed = 0;
    foreach (NM_CLASSES as $nmRow) {
        [$ref, $name, $from, $to] = $nmRow;
        $pstatus = $nmRow[4] ?? 'complete';
        $pid = (int) Db::value('SELECT id FROM programmes WHERE legacy_id = ?', [$ref]);
        $kids = nm_children_for($name);
        if ($post) {
            if (!$pid) {
                $pid = (int) Db::insert('programmes', [
                    'legacy_id' => $ref, 'name' => $name, 'type' => 'class', 'status' => $pstatus,
                    'starts_on' => $from, 'ends_on' => $to, 'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $added++;
            }
            foreach ($kids as $cid => $fid) {
                $placed += Db::run(
                    "INSERT IGNORE INTO enrolments (programme_id, child_id, family_id, status) VALUES (?, ?, ?, 'active')",
                    [$pid, $cid, $fid]
                )->rowCount();
            }
        }
        $rows[] = [$ref, $name, $pid, count($kids), $pid ? (int) Db::value('SELECT COUNT(*) FROM enrolments WHERE programme_id = ?', [$pid]) : 0];
    }
    if ($post) {
        audit('nm_classes_added', null, null, ['classes' => $added, 'places' => $placed]);
        flash("Added $added New Members classes and $placed class places.");
        redirect('/admin/nm-classes');
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<pre id="nm">';
    foreach ($rows as $r) {
        echo e(implode(' | ', $r)), "\n";
    }
    echo '</pre>';
}
