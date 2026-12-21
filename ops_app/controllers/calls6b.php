<?php
declare(strict_types=1);

/*
 * One-off copy of the call history from 6B into Ops.
 * 6B keeps each call as a "New Recent Call Record" note on the contact. Those are read in the browser
 * (logged into 6B) and sent here in batches with a short-lived token from Admin → 6B call history.
 * Calls are matched to families on the CS number (families.legacy_id) and never added twice (source_ref).
 */

const CALLS6B_ORIGIN = 'https://c269.d16b.ws';

function calls6b_token(bool $new = false): string
{
    $t = bk_get('calls6b_token');
    $until = (int) bk_get('calls6b_token_until', '0');
    if ($new || $t === '' || $until < time()) {
        $t = bin2hex(random_bytes(20));
        bk_set('calls6b_token', $t);
        bk_set('calls6b_token_until', (string) (time() + 6 * 3600));
    }
    return $t;
}

/** "13/10/2026 14:28" → "2026-10-13 14:28:00" */
function calls6b_when(string $s): ?string
{
    $dt = DateTime::createFromFormat('!d/m/Y H:i', trim($s)) ?: DateTime::createFromFormat('!d/m/Y', trim($s));
    return $dt ? $dt->format('Y-m-d H:i:s') : null;
}

/** POST /api/6b-calls (text/plain JSON from the 6B tab) */
function api_calls6b(): void
{
    header('Access-Control-Allow-Origin: ' . CALLS6B_ORIGIN);
    header('Vary: Origin');
    $in = json_decode((string) file_get_contents('php://input'), true);
    $token = (string) ($in['token'] ?? '');
    $saved = bk_get('calls6b_token');
    if ($saved === '' || (int) bk_get('calls6b_token_until', '0') < time() || !hash_equals($saved, $token)) {
        api_json(['ok' => false, 'error' => 'bad or expired token'], 403);
    }
    $n = ['added' => 0, 'already' => 0, 'no_family' => 0, 'bad' => 0];
    $famCache = [];
    foreach (array_slice((array) ($in['calls'] ?? []), 0, 2000) as $c) {
        $ref = (int) ($c['ref'] ?? 0);
        $noteId = (int) ($c['note_id'] ?? 0);
        $at = calls6b_when((string) ($c['at'] ?? ''));
        if (!$ref || !$noteId || !$at) {
            $n['bad']++;
            continue;
        }
        $famCache[$ref] ??= (int) Db::value('SELECT id FROM families WHERE legacy_id = ? ORDER BY id LIMIT 1', [$ref]);
        if (!$famCache[$ref]) {
            $n['no_family']++;
            continue;
        }
        $outcome = mb_substr(trim((string) ($c['outcome'] ?? '')), 0, 40) ?: 'Unknown';
        $done = Db::run(
            'INSERT IGNORE INTO calls (family_id, outcome, notes, whatsapp, called_at, caller_name, source_ref) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$famCache[$ref], $outcome, mb_substr(trim((string) ($c['notes'] ?? '')), 0, 5000) ?: null, !empty($c['wa']) ? 1 : 0, $at,
                mb_substr(trim((string) ($c['by'] ?? '')), 0, 80) ?: null, '6b-note-' . $noteId]
        )->rowCount();
        $n[$done ? 'added' : 'already']++;
    }
    bk_set('calls6b_last', date('Y-m-d H:i:s'));
    api_json(['ok' => true] + $n);
}

/** GET /admin/6b-calls */
function admin_calls6b(): void
{
    Auth::requireAdmin();
    $stats = Db::one("SELECT COUNT(*) AS n, COUNT(DISTINCT family_id) AS fams, MIN(called_at) AS first, MAX(called_at) AS last FROM calls WHERE source_ref LIKE '6b-note-%'");
    render('admin/calls6b', [
        'title' => '6B call history',
        'stats' => $stats,
        'token' => calls6b_token(),
        'until' => date('H:i', (int) bk_get('calls6b_token_until', '0')),
        'last' => bk_get('calls6b_last'),
    ]);
}

