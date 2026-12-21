<?php
declare(strict_types=1);

/*
 * Ops Mail: quick delete / archive / move (13 Nov 2026).
 *   POST /mail/bulk   from the email list: one email (quick=trash:ID | archive:ID | move:ID:FOLDER) or the
 *                     ticked ones (ids[] + do=trash|archive|move|read|unread, to=FOLDER for move)
 *   POST /mail/undo   puts the last moved emails back where they were (offered for 10 minutes)
 * "Delete" always means move to the mailbox's Trash folder.
 */

/** Remember what was just moved so it can be undone. $items = [[msg id, folder id it came from], ...] */
function mail_undo_set(array $items, string $label): void
{
    if ($items) {
        $_SESSION['mail_undo'] = ['at' => time(), 'items' => $items, 'label' => $label];
    }
}

/** The undo offer for the list page, or null. */
function mail_undo_offer(): ?array
{
    $u = $_SESSION['mail_undo'] ?? null;
    return $u && time() - (int) $u['at'] < 600 ? $u : null;
}

/** Move emails (already checked as allowed) to a folder; returns the undo items for the ones that moved. */
function mail_move_many(array $msgs, string $kindOrId): array
{
    $done = [];
    $destCache = [];
    foreach ($msgs as $m) {
        $boxId = (int) $m['box_id'];
        $key = $boxId . ':' . $kindOrId;
        if (!array_key_exists($key, $destCache)) {
            $destCache[$key] = ctype_digit($kindOrId)
                ? Db::one('SELECT * FROM mail_folders WHERE id = ? AND box_id = ?', [(int) $kindOrId, $boxId])
                : (in_array($kindOrId, ['archive', 'trash', 'inbox', 'junk'], true) ? mx_special_folder($m['box'], $kindOrId) : null);
        }
        $dest = $destCache[$key];
        if ($dest && (int) $dest['id'] !== (int) $m['folder_id'] && mx_move($m, $dest)) {
            $done[] = [(int) $m['id'], (int) $m['folder_id'], $dest['name']];
        }
    }
    return $done;
}

/** POST /mail/bulk */
function mail_bulk(): void
{
    Auth::require();
    mx_tables();
    $back = mail_back('/mail');
    $quick = (string) input('quick', '');
    $ids = [];
    $do = '';
    $to = '';
    if ($quick !== '') {
        $p = explode(':', $quick);
        $do = $p[0] ?? '';
        $ids = [(int) ($p[1] ?? 0)];
        $to = (string) ($p[2] ?? '');
    } else {
        $do = (string) input('do', '');
        $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
        $to = (string) input('to', '');
    }
    $ids = array_slice(array_values(array_unique(array_filter($ids))), 0, 500);
    if (!$ids) {
        flash('Tick at least one email first.', 'warn');
        redirect($back);
    }
    $msgs = [];
    foreach ($ids as $id) {
        $m = Db::one('SELECT * FROM mail_msgs WHERE id = ?', [$id]);
        if ($m && ($box = mx_box_allowed((int) $m['box_id']))) {
            $m['box'] = $box;
            $m['folder'] = Db::one('SELECT * FROM mail_folders WHERE id = ?', [(int) $m['folder_id']]);
            $msgs[] = $m;
        }
    }
    $n = count($msgs);
    $word = fn(int $k) => $k . ' email' . ($k === 1 ? '' : 's');
    switch ($do) {
        case 'trash':
        case 'archive':
        case 'move':
            $target = $do === 'move' ? $to : $do;
            if ($target === '' || ($do === 'move' && !ctype_digit($target))) {
                flash('Choose a folder to move to.', 'warn');
                redirect($back);
            }
            $done = mail_move_many($msgs, $target);
            if (!$done) {
                flash('Nothing was moved (the email may already be in that folder, or was moved in another mail program).', 'warn');
                redirect($back);
            }
            $label = ($do === 'trash' ? 'Deleted ' : 'Moved ') . $word(count($done)) . ($do === 'trash' ? ' (moved to Trash)' : ' to ' . $done[0][2]);
            mail_undo_set(array_map(fn($d) => [$d[0], $d[1]], $done), $label);
            audit('mail_moved', null, null, ['msgs' => array_column($done, 0), 'to' => $done[0][2]]);
            flash($label . '.' . (count($done) < $n ? ' ' . $word($n - count($done)) . ' could not be moved.' : ''));
            break;
        case 'read':
        case 'unread':
            foreach ($msgs as $m) {
                $do === 'read' ? mx_set_flags($m, 'S') : mx_set_flags($m, '', 'S');
            }
            unset($_SESSION['mail_unread_at']);
            flash('Marked ' . $word($n) . ' as ' . $do . '.');
            break;
        default:
            flash('Choose what to do with the ticked emails.', 'warn');
    }
    redirect($back);
}

/** POST /mail/undo */
function mail_undo(): void
{
    Auth::require();
    mx_tables();
    $u = mail_undo_offer();
    unset($_SESSION['mail_undo']);
    $back = mail_back('/mail');
    if (!$u) {
        flash('There is nothing to undo.', 'warn');
        redirect($back);
    }
    $n = 0;
    foreach ($u['items'] as [$id, $fromFolder]) {
        $m = Db::one('SELECT * FROM mail_msgs WHERE id = ?', [(int) $id]);
        if (!$m || !($box = mx_box_allowed((int) $m['box_id']))) {
            continue;
        }
        $m['box'] = $box;
        $m['folder'] = Db::one('SELECT * FROM mail_folders WHERE id = ?', [(int) $m['folder_id']]);
        $dest = Db::one('SELECT * FROM mail_folders WHERE id = ? AND box_id = ?', [(int) $fromFolder, (int) $m['box_id']]);
        if ($dest && mx_move($m, $dest)) {
            $n++;
        }
    }
    flash($n ? 'Undone: ' . $n . ' email' . ($n === 1 ? '' : 's') . ' put back.' : 'Those emails could not be put back.', $n ? 'ok' : 'bad');
    redirect($back);
}

/** The folder picker used by the quick "Move" buttons (needs mail.js; without it, use the Move-to list). */
function mail_folder_picker(array $folders): string
{
    $html = '<div class="mx-pick" id="mx-pick" hidden><input type="search" placeholder="Find a folder…" aria-label="Find a folder" data-mx-pick-filter><div class="mx-pick-list">';
    foreach ($folders as $f) {
        $html .= '<button type="button" data-fid="' . (int) $f['id'] . '">' . e($f['name']) . '</button>';
    }
    return $html . '</div></div>';
}

/** POST /mail/read-all — mark every unread email in a folder (f) or the whole mailbox (no f) as read, on the server too. */
function mail_read_all(): void
{
    Auth::require();
    mx_tables();
    $box = mx_box_allowed((int) input('b', 0)) ?? not_found();
    $fid = (int) input('f', 0);
    @set_time_limit(300);
    $rows = Db::all('SELECT * FROM mail_msgs WHERE box_id = ? AND seen = 0' . ($fid ? ' AND folder_id = ' . $fid : '') . ' AND created_at <= NOW()', [(int) $box['id']]);
    $folders = [];
    $n = 0;
    foreach ($rows as $m) {
        $m['box'] = $box;
        $m['folder'] = $folders[(int) $m['folder_id']] ??= Db::one('SELECT * FROM mail_folders WHERE id = ?', [(int) $m['folder_id']]);
        if (mx_set_flags($m, 'S', '', false)) {
            $n++;
        }
    }
    foreach (array_keys($folders) as $f) {
        mx_folder_counts((int) $f);
    }
    unset($_SESSION['mail_unread_at']);
    audit('mail_read_all', null, null, ['box' => $box['local'], 'folder' => $fid ?: null, 'n' => $n]);
    flash('Marked ' . $n . ' email' . ($n === 1 ? '' : 's') . ' as read' . (count($rows) > $n ? ' (' . (count($rows) - $n) . ' could not be changed)' : '') . '.');
    redirect(mail_back('/mail?b=' . (int) $box['id']));
}
