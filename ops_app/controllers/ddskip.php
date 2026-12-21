<?php
declare(strict_types=1);

/*
 * Leaving a family out of a Direct Debit run (10 Nov 2026). Some customers ask not to be collected on the DD date.
 * Anyone can do it from the family page ("Next Direct Debit run"); Ben can also do it on the DD upload file page.
 * It takes the family out of the file for that term (dd_skips) without touching their Active Member / Live DD status.
 * On the DD page they show under "Left out of this run at their request", with "Put back in".
 * Their invoices for that term also start unticked on Bulk payments, so a DD payment isn't recorded for them by mistake.
 * It only applies to that term (any run whose term starts within 31 days of the date given): the next term's run
 * includes them again.
 */

function dd_skip_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS dd_skips (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        family_id INT UNSIGNED NOT NULL,
        term_start DATE NOT NULL,
        reason VARCHAR(200) NULL,
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY family_term (family_id, term_start),
        KEY term (term_start)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready = true;
}

/** Why a family is left out of the run for this term ('' if no reason was given), or null when they're in it. */
function dd_skip_reason(int $fid, string $termStart): ?string
{
    static $cache = [];
    if (!isset($cache[$termStart])) {
        dd_skip_table();
        $cache[$termStart] = [];
        foreach (Db::all('SELECT family_id, reason FROM dd_skips WHERE term_start BETWEEN ? - INTERVAL 31 DAY AND ? + INTERVAL 31 DAY', [$termStart, $termStart]) as $r) {
            $cache[$termStart][(int) $r['family_id']] = (string) $r['reason'];
        }
    }
    return $cache[$termStart][$fid] ?? null;
}

/** Invoices for a class term the family has been left out of: [invoice id => label]. */
function dd_skip_invoices(array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    dd_skip_table();
    $out = [];
    foreach (Db::all(
        'SELECT i.id, s.reason FROM invoices i
         JOIN programmes p ON p.id = i.programme_id
         JOIN dd_skips s ON s.family_id = i.family_id AND p.starts_on BETWEEN s.term_start - INTERVAL 31 DAY AND s.term_start + INTERVAL 31 DAY
         WHERE i.id IN (' . implode(',', $ids) . ')'
    ) as $r) {
        $out[(int) $r['id']] = 'Left out of the DD run' . ((string) $r['reason'] !== '' ? ': ' . $r['reason'] : '');
    }
    return $out;
}

/** Hidden fields that keep the DD upload page's settings on the Leave out / Put back in buttons. */
function dd_skip_hidden(string $term, string $due, float $half, float $split, bool $test): string
{
    $keep = ['term' => $term, 'due' => $due, 'half' => number_format($half, 2, '.', ''), 'split' => number_format($split, 2, '.', '')];
    if ($test) {
        $keep['test'] = '1';
    }
    $h = '';
    foreach ($keep as $k => $v) {
        $h .= '<input type="hidden" name="' . $k . '" value="' . e($v) . '">';
    }
    return $h;
}

/** Back to where the button was pressed: the family page, or the DD upload page with the same settings. */
function dd_skip_back(): string
{
    $back = (string) input('back', '');
    if (str_starts_with($back, '/') && !str_starts_with($back, '//')) {
        return $back;
    }
    $keep = [];
    foreach (['term', 'due', 'half', 'split', 'test'] as $k) {
        $v = trim((string) input($k, ''));
        if ($v !== '') {
            $keep[$k] = $v;
        }
    }
    return '/invoices/dd-export' . ($keep ? '?' . http_build_query($keep) : '');
}

/** POST /invoices/dd-export/skip — leave a family out of this term's DD run (anyone can). */
function dd_skip_save(): void
{
    Auth::require();
    dd_skip_table();
    $fid = (int) input('family_id', 0);
    $term = (string) input('term', '');
    $family = Db::one('SELECT id, name, membership_status FROM families WHERE id = ?', [$fid]);
    if (!$family || !valid_date($term)) {
        flash('Couldn’t leave that family out: the family or the term date is missing.', 'bad');
        redirect(dd_skip_back());
    }
    $reason = mb_substr(trim((string) input('reason', '')), 0, 200);
    Db::run('DELETE FROM dd_skips WHERE family_id = ? AND term_start BETWEEN ? - INTERVAL 31 DAY AND ? + INTERVAL 31 DAY', [$fid, $term, $term]);
    Db::run(
        'INSERT INTO dd_skips (family_id, term_start, reason, created_by) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE reason = VALUES(reason), created_by = VALUES(created_by), created_at = NOW()',
        [$fid, $term, $reason !== '' ? $reason : null, Auth::id()]
    );
    Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => Auth::id(),
        'body' => 'Left out of the Direct Debit run for the term starting ' . fdate($term) . ($reason !== '' ? " ($reason)" : '')
            . '. Status unchanged (' . ((string) $family['membership_status'] !== '' ? $family['membership_status'] : 'no status')
            . '). Their payment for that term needs collecting another way.']);
    audit('dd_skip_added', 'family', $fid, ['term' => $term, 'reason' => $reason]);
    flash($family['name'] . ' left out of this DD run. Their status hasn’t changed.');
    redirect(dd_skip_back());
}

/** POST /invoices/dd-export/unskip — put a family back into this term's DD run (anyone can). */
function dd_skip_remove(): void
{
    Auth::require();
    dd_skip_table();
    $fid = (int) input('family_id', 0);
    $term = (string) input('term', '');
    if (!valid_date($term)) {
        redirect(dd_skip_back());
    }
    $n = Db::run('DELETE FROM dd_skips WHERE family_id = ? AND term_start BETWEEN ? - INTERVAL 31 DAY AND ? + INTERVAL 31 DAY', [$fid, $term, $term])->rowCount();
    if ($n) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => Auth::id(),
            'body' => 'Put back into the Direct Debit run for the term starting ' . fdate($term) . '.']);
        audit('dd_skip_removed', 'family', $fid, ['term' => $term]);
        flash('Put back into this DD run.');
    }
    redirect(dd_skip_back());
}

/** "Next Direct Debit run" box for the family page: whether they're left out, and the form to leave them out. */
function dd_skip_family_panel(array $family): string
{
    dd_skip_table();
    $fid = (int) $family['id'];
    $skips = Db::all('SELECT term_start, reason FROM dd_skips WHERE family_id = ? AND term_start >= CURDATE() - INTERVAL 31 DAY ORDER BY term_start', [$fid]);
    $isDD = strcasecmp((string) ($family['dd_status'] ?? ''), 'DD') === 0 || stripos((string) ($family['membership_status'] ?? ''), 'DD') !== false;
    if (!$skips && !$isDD) {
        return '';
    }
    $back = '/families/' . $fid;
    $next = function_exists('dd_export_term_start') ? (string) (dd_export_term_start() ?? '') : '';
    $status = (string) ($family['membership_status'] ?? '');
    $h = '<section class="card"><div class="card-head"><h2>Next Direct Debit run</h2></div>';
    foreach ($skips as $s) {
        $h .= '<p><span class="badge warn">Left out</span> of the DD run for the term starting <b>' . e(fdate($s['term_start'])) . '</b>'
            . ((string) $s['reason'] !== '' ? ' (' . e($s['reason']) . ')' : '') . '. Their status stays ' . e($status !== '' ? $status : 'as it is') . '.</p>'
            . '<form method="post" action="/invoices/dd-export/unskip" class="inline-form">' . csrf_field()
            . '<input type="hidden" name="family_id" value="' . $fid . '"><input type="hidden" name="term" value="' . e($s['term_start']) . '">'
            . '<input type="hidden" name="back" value="' . e($back) . '"><button class="small">Put back in</button></form>';
    }
    if ($skips) {
        return $h . '</section>';
    }
    $h .= '<p class="muted small">If they’ve asked not to be collected on the Direct Debit date, leave them out of that term’s run. Their status doesn’t change, and the next term’s run includes them again.</p>';
    $h .= '<form method="post" action="/invoices/dd-export/skip" class="row">' . csrf_field()
        . '<input type="hidden" name="family_id" value="' . $fid . '"><input type="hidden" name="back" value="' . e($back) . '">'
        . '<label>Term starting<input type="date" name="term" value="' . e($next) . '" required></label>'
        . '<label class="grow">Why<input name="reason" maxlength="200" placeholder="e.g. paying by card on the 15th"></label>'
        . '<button>Leave out of the DD run</button></form>';
    if ($next === '') {
        $h .= '<p class="hint">Next term’s classes aren’t in Ops yet, so put the date next term starts.</p>';
    }
    return $h . '</section>';
}
