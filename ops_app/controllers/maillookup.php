<?php
declare(strict_types=1);

/*
 * Ops Mail: customer search in the To / Cc / Bcc boxes (13 Nov 2026).
 *   GET /mail/lookup?q=olivia bagley   → JSON list of families with an email address
 * Matches the family name, email addresses, children's names or a CS number. mail.js shows the list as you type
 * and, on picking one, puts "Name <email>" in the box and links the email to that family (for templates and notes).
 */

function mail_lookup(): void
{
    Auth::require();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    $q = trim((string) input('q', ''));
    if (mb_strlen($q) < 2) {
        echo '[]';
        return;
    }
    $where = ["((f.email IS NOT NULL AND f.email <> '') OR (f.email2 IS NOT NULL AND f.email2 <> ''))"];
    $params = [];
    if (preg_match('/^(cs)?\s*(\d{3,})$/i', $q, $m)) {
        $where[] = 'f.legacy_id = ?';
        $params[] = (int) $m[2];
    } else {
        foreach (array_slice(preg_split('/\s+/', $q) ?: [], 0, 5) as $w) {
            if ($w === '') {
                continue;
            }
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $w) . '%';
            $where[] = '(f.name LIKE ? OR f.email LIKE ? OR f.email2 LIKE ?
                OR EXISTS (SELECT 1 FROM children c WHERE c.family_id = f.id AND CONCAT_WS(\' \', c.first_name, c.last_name) LIKE ?))';
            array_push($params, $like, $like, $like, $like);
        }
    }
    $starts = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q) . '%';
    $rows = Db::all('SELECT f.id, f.name, f.email, f.email2, f.legacy_id,
            (SELECT GROUP_CONCAT(c.first_name ORDER BY c.id DESC SEPARATOR \', \') FROM children c WHERE c.family_id = f.id) kids
        FROM families f WHERE ' . implode(' AND ', $where) . '
        ORDER BY (f.name LIKE ?) DESC, f.id DESC LIMIT 12', array_merge($params, [$starts]));
    $out = [];
    foreach ($rows as $r) {
        [$parent, $child] = mail_family_words($r);
        foreach (array_unique(array_filter([trim((string) $r['email']), trim((string) $r['email2'])])) as $email) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $out[] = [
                'family_id' => (int) $r['id'],
                'name' => trim((string) $r['name']),
                'email' => strtolower($email),
                'cs' => $r['legacy_id'] ? 'CS' . (int) $r['legacy_id'] : '',
                'kids' => mb_strimwidth((string) $r['kids'], 0, 60, '…'),
                'parent' => $parent,
                'child' => $child,
            ];
        }
    }
    echo json_encode(array_slice($out, 0, 12), JSON_UNESCAPED_UNICODE);
}

/** The wording of an email sent from Ops, for the customer's notes: the new text only (no quoted reply), plus a link. */
function mail_note_text(string $text, ?int $sentId): string
{
    $text = str_replace("\r", '', $text);
    $cut = preg_split('/\n\s*(On .{5,160}wrote:|-{5,} Forwarded message -{5,})/i', "\n" . $text);
    $text = (string) ($cut[0] ?? $text);
    $lines = array_filter(explode("\n", $text), fn($l) => !str_starts_with(ltrim($l), '>'));
    $text = trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    if (function_exists('mx_mask_numbers')) {
        $text = mx_mask_numbers($text);
    }
    $out = $text !== '' ? "\n\n" . mb_strimwidth($text, 0, 3000, '…') : '';
    return $out . ($sentId ? "\n\nOpen in Ops: https://ops.catalansoccer.com/mail/m/" . $sentId : '');
}
