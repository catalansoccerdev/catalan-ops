<?php
declare(strict_types=1);

/*
 * Copy of the 6B "Tags" field into Ops tags (20 Oct 2026). The 6B parents list was read in the logged-in
 * 6B tab and sent here with the token from Admin → 6B call history, like the calls and tasks.
 * Each family (matched on the CS number, families.legacy_id) gets its 6B tag with source '6b'.
 * A 6B tag with commas becomes several tags. Never adds a tag twice. Safe to re-run.
 */

function tags6b_clean(string $t): string
{
    $t = str_replace(['Â£', 'Â'], ['£', ''], $t);
    $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = trim(preg_replace('/\s+/u', ' ', $t));
    return mb_substr($t, 0, 60);
}

/** POST /api/6b-tags */
function api_tags6b(): void
{
    header('Access-Control-Allow-Origin: ' . CALLS6B_ORIGIN);
    header('Vary: Origin');
    $in = json_decode((string) file_get_contents('php://input'), true);
    $token = (string) ($in['token'] ?? '');
    $saved = bk_get('calls6b_token');
    if ($saved === '' || (int) bk_get('calls6b_token_until', '0') < time() || !hash_equals($saved, $token)) {
        api_json(['ok' => false, 'error' => 'bad or expired token'], 403);
    }
    $n = ['added' => 0, 'already' => 0, 'no_family' => 0, 'families' => 0, 'new_tags' => 0];
    $tagIds = [];
    foreach (array_slice((array) ($in['rows'] ?? []), 0, 2000) as $r) {
        $ref = (int) ($r['ref'] ?? 0);
        $raw = (string) ($r['tag'] ?? '');
        if (!$ref || trim($raw) === '') {
            continue;
        }
        $fid = (int) Db::value('SELECT id FROM families WHERE legacy_id = ? ORDER BY id LIMIT 1', [$ref]);
        if (!$fid) {
            $n['no_family']++;
            continue;
        }
        $n['families']++;
        foreach (array_unique(array_filter(array_map('tags6b_clean', explode(',', $raw)))) as $name) {
            $key = mb_strtolower($name);
            if (!isset($tagIds[$key])) {
                $id = (int) Db::value('SELECT id FROM tags WHERE name = ?', [$name]);
                if (!$id) {
                    $id = Db::insert('tags', ['name' => $name]);
                    $n['new_tags']++;
                }
                $tagIds[$key] = $id;
            }
            $done = Db::run(
                "INSERT IGNORE INTO taggings (tag_id, related_type, related_id, source) VALUES (?, 'family', ?, '6b')",
                [$tagIds[$key], $fid]
            )->rowCount();
            $n[$done ? 'added' : 'already']++;
        }
    }
    api_json(['ok' => true] + $n);
}