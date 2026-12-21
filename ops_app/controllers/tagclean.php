<?php
declare(strict_types=1);

/*
 * Tag clean-up (20 Oct 2026): take the tags off customers who have been lapsed for more than 6 months.
 * "Lapsed for more than 6 months" = status starts "Lapsed" and none of the family's children has been in any
 * class (including the Lapsed Members classes) that ended in the last 6 months or hasn't ended.
 * Only real tags are removed; payment references (RC, one-off, DD refs, SO) stay.
 * GET /admin/tag-clean = preview (admin), POST = do it. Tags left on nobody are deleted.
 */

/** Family ids lapsed for more than 6 months (worked out in PHP so it stays quick). */
function tagclean_ids(): array
{
    $recent = [];
    foreach (Db::all(
        "SELECT e.family_id, c.family_id AS child_family FROM enrolments e JOIN programmes p ON p.id = e.programme_id
         LEFT JOIN children c ON c.id = e.child_id
         WHERE p.ends_on IS NULL OR p.ends_on >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)"
    ) as $r) {
        $recent[(int) $r['family_id']] = true;
        $recent[(int) $r['child_family']] = true;
    }
    $ids = [];
    foreach (Db::all("SELECT id FROM families WHERE membership_status LIKE 'Lapsed%'") as $f) {
        if (!isset($recent[(int) $f['id']])) {
            $ids[] = (int) $f['id'];
        }
    }
    return $ids;
}

/** SQL condition on f (families) for those ids. */
function tagclean_where(): string
{
    $ids = tagclean_ids();
    return 'f.id IN (' . ($ids ? implode(',', $ids) : '0') . ')';
}

/** GET /admin/tag-clean */
function admin_tag_clean(): void
{
    Auth::requireAdmin();
    tag_kinds_ready();
    $w = tagclean_where();
    $fams = (int) Db::value("SELECT COUNT(*) FROM families f WHERE $w");
    $withTags = Db::one(
        "SELECT COUNT(DISTINCT tg.related_id) AS fams, COUNT(*) AS n FROM taggings tg JOIN tags t ON t.id = tg.tag_id
         JOIN families f ON f.id = tg.related_id WHERE tg.related_type = 'family' AND t.kind = 'tag' AND $w"
    );
    $top = Db::all(
        "SELECT t.name, COUNT(*) AS n,
            (SELECT COUNT(*) FROM taggings x WHERE x.tag_id = t.id) AS total
         FROM taggings tg JOIN tags t ON t.id = tg.tag_id JOIN families f ON f.id = tg.related_id
         WHERE tg.related_type = 'family' AND t.kind = 'tag' AND $w GROUP BY t.id ORDER BY n DESC"
    );
    api_json([
        'lapsed_6m_families' => $fams,
        'families_with_tags' => (int) $withTags['fams'],
        'tags_to_remove' => (int) $withTags['n'],
        'tag_names_affected' => count($top),
        'tag_names_emptied' => count(array_filter($top, fn($t) => (int) $t['n'] === (int) $t['total'])),
        'by_tag' => array_map(fn($t) => $t['name'] . ' ' . $t['n'] . '/' . $t['total'], $top),
    ]);
}

/** POST /admin/tag-clean */
function admin_tag_clean_run(): void
{
    Auth::requireAdmin();
    tag_kinds_ready();
    $w = tagclean_where();
    $ids = array_map('intval', array_column(Db::all(
        "SELECT DISTINCT tg.related_id FROM taggings tg JOIN tags t ON t.id = tg.tag_id JOIN families f ON f.id = tg.related_id
         WHERE tg.related_type = 'family' AND t.kind = 'tag' AND $w"
    ), 'related_id'));
    $removed = 0;
    foreach (array_chunk($ids, 500) as $chunk) {
        $in = implode(',', $chunk);
        // Keep a record on each family of what was taken off
        foreach (Db::all("SELECT tg.related_id, GROUP_CONCAT(t.name ORDER BY t.name SEPARATOR ', ') AS names FROM taggings tg JOIN tags t ON t.id = tg.tag_id
                          WHERE tg.related_type = 'family' AND t.kind = 'tag' AND tg.related_id IN ($in) GROUP BY tg.related_id") as $g) {
            Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $g['related_id'], 'user_id' => Auth::id(),
                'body' => 'Old tags removed (lapsed for over 6 months): ' . $g['names']]);
        }
        $removed += Db::run(
            "DELETE tg FROM taggings tg JOIN tags t ON t.id = tg.tag_id
             WHERE tg.related_type = 'family' AND t.kind = 'tag' AND tg.related_id IN ($in)"
        )->rowCount();
    }
    $emptied = Db::run("DELETE t FROM tags t LEFT JOIN taggings tg ON tg.tag_id = t.id WHERE t.kind = 'tag' AND tg.tag_id IS NULL")->rowCount();
    audit('tags_cleaned_lapsed', null, null, ['families' => count($ids), 'removed' => $removed, 'tags_deleted' => $emptied]);
    api_json(['ok' => true, 'families' => count($ids), 'removed' => $removed, 'tags_deleted' => $emptied]);
}