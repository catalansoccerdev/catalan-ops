<?php
declare(strict_types=1);

/*
 * One-off copy of the open tasks from 6B into Ops (19 Oct 2026), the same way as the call history:
 * read in the logged-in 6B tab and sent here with the token from Admin → 6B call history.
 * Never adds a task twice (tasks.legacy_id = the 6B task id).
 */

/** "Mon 27th Jan 2025" → "2025-01-27" */
function tasks6b_date(string $s): ?string
{
    $s = preg_replace('/(\d+)(st|nd|rd|th)/', '$1', trim($s));
    $t = $s !== '' ? strtotime($s) : false;
    return $t ? date('Y-m-d', $t) : null;
}

/** POST /api/6b-tasks */
function api_tasks6b(): void
{
    header('Access-Control-Allow-Origin: ' . CALLS6B_ORIGIN);
    header('Vary: Origin');
    $in = json_decode((string) file_get_contents('php://input'), true);
    $token = (string) ($in['token'] ?? '');
    $saved = bk_get('calls6b_token');
    if ($saved === '' || (int) bk_get('calls6b_token_until', '0') < time() || !hash_equals($saved, $token)) {
        api_json(['ok' => false, 'error' => 'bad or expired token'], 403);
    }
    $users = [];
    foreach (Db::all('SELECT id, name FROM users') as $u) {
        $users[mb_strtolower(trim($u['name']))] = (int) $u['id'];
    }
    $n = ['added' => 0, 'already' => 0, 'no_customer' => 0, 'bad' => 0];
    foreach (array_slice((array) ($in['tasks'] ?? []), 0, 500) as $t) {
        $id6b = (int) ($t['id'] ?? 0);
        $title = trim((string) ($t['title'] ?? ''));
        if (!$id6b || $title === '') {
            $n['bad']++;
            continue;
        }
        $relType = null;
        $relId = null;
        if (!empty($t['contact'])) {
            $relId = (int) Db::value('SELECT id FROM families WHERE legacy_id = ? ORDER BY id LIMIT 1', [(int) $t['contact']]) ?: null;
            $relType = $relId ? 'family' : null;
        } elseif (!empty($t['child'])) {
            $relId = (int) Db::value('SELECT id FROM children WHERE legacy_id = ? ORDER BY id LIMIT 1', [(int) $t['child']]) ?: null;
            $relType = $relId ? 'child' : null;
        }
        if (!$relId && (!empty($t['contact']) || !empty($t['child']) || !empty($t['regarding']))) {
            $n['no_customer']++;
        }
        $resp = array_values(array_filter(array_map('trim', (array) ($t['responsible'] ?? []))));
        $first = $resp[0] ?? '';
        $uid = $users[mb_strtolower($first)] ?? null;
        $extra = [];
        if (count($resp) > 1) {
            $extra[] = 'Also for: ' . implode(', ', array_slice($resp, 1));
        }
        if (!$relId && !empty($t['regarding'])) {
            $extra[] = 'Regarding: ' . trim((string) $t['regarding']);
        }
        if (!empty($t['by'])) {
            $extra[] = 'Set by ' . trim((string) $t['by']) . ' in 6B';
        }
        $done = Db::run(
            'INSERT IGNORE INTO tasks (legacy_id, title, board, assigned_to, assignee_name, due_on, related_type, related_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [$id6b, mb_substr($title . ($extra ? "\n(" . implode('. ', $extra) . ')' : ''), 0, 2000),
             mb_substr(trim((string) ($t['category'] ?? '')) ?: 'General', 0, 60), $uid, $uid ? null : (mb_substr($first, 0, 120) ?: null),
             tasks6b_date((string) ($t['due'] ?? '')), $relType, $relId]
        )->rowCount();
        $n[$done ? 'added' : 'already']++;
    }
    api_json(['ok' => true] + $n);
}
