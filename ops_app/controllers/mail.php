<?php
declare(strict_types=1);

/*
 * Ops Mail: pages (13 Nov 2026). See controllers/mailcore.php for how it works with the server's mailboxes.
 *   /mail                      list (mailbox ?b=, folder ?f=, view ?v=all|todo|mine|unassigned|done, search ?q=)
 *   /mail/m/{id}               conversation (marks it read), actions below
 *   /mail/m/{id}/body          the email's HTML for the sandboxed frame (?img=1 shows pictures)
 *   /mail/m/{id}/att/{n}       download an attachment
 *   /mail/compose              new email / reply (?reply=id, ?all=1) / forward (?fwd=id) / to a family (?family=id)
 *   /mail/settings             mailboxes (admins), templates (everyone)
 * Family page → Comms tab: the family's emails (mail_family_panel).
 */

function mail_csp_with_frame(): void
{
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-src 'self' https://www.youtube-nocookie.com; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'");
}

function mail_staff(): array
{
    return Db::all("SELECT id, name FROM users WHERE active = 1 AND role <> 'coach' ORDER BY name");
}

function mail_back(string $default): string
{
    $b = (string) input('back', '');
    return $b !== '' && str_starts_with($b, '/') && !str_starts_with($b, '//') ? $b : $default;
}

/** GET /mail */
function mail_index(): void
{
    Auth::require();
    mx_tables();
    $boxes = mx_my_boxes();
    if (!$boxes) {
        render('mail/none', ['title' => 'Mail']);
        return;
    }
    $box = mx_box_allowed((int) input('b', 0)) ?? $boxes[0];
    $folders = Db::all('SELECT * FROM mail_folders WHERE box_id = ? ORDER BY FIELD(kind, "inbox", "sent", "archive", "drafts", "other", "junk", "trash"), name', [(int) $box['id']]);
    $folder = null;
    $fid = (int) input('f', 0);
    foreach ($folders as $f) {
        if (($fid && (int) $f['id'] === $fid) || (!$fid && $f['kind'] === 'inbox')) {
            $folder = $f;
        }
    }
    $folder ??= $folders[0] ?? null;
    $q = trim((string) input('q', ''));
    $v = (string) input('v', 'all');
    if (!in_array($v, ['all', 'todo', 'mine', 'unassigned', 'done', 'unread'], true)) {
        $v = 'all';
    }
    [$offset, $per, $page] = paging(50);
    $rows = [];
    $total = 0;
    if ($folder || $q !== '') {
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = 'm.box_id = ?';
            $params[] = (int) $box['id'];
            foreach (preg_split('/\s+/', $q) ?: [] as $w) {
                if ($w === '') {
                    continue;
                }
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $w) . '%';
                $where[] = '(m.subject LIKE ? OR m.from_addr LIKE ? OR m.from_name LIKE ? OR m.to_addrs LIKE ? OR m.snippet LIKE ? OR fa.name LIKE ?)';
                array_push($params, $like, $like, $like, $like, $like, $like);
            }
        } else {
            $where[] = 'm.folder_id = ?';
            $params[] = (int) $folder['id'];
        }
        $me = (int) Auth::id();
        match ($v) {
            'todo' => $where[] = "COALESCE(t.status, 'open') = 'open' AND m.outgoing = 0",
            'mine' => array_push($where, "t.assigned_to = $me", "COALESCE(t.status, 'open') = 'open'"),
            'unassigned' => $where[] = "t.assigned_to IS NULL AND COALESCE(t.status, 'open') = 'open' AND m.outgoing = 0",
            'done' => $where[] = "t.status = 'done'",
            'unread' => $where[] = 'm.seen = 0',
            default => null,
        };
        $from = 'FROM mail_msgs m LEFT JOIN mail_threads t ON t.box_id = m.box_id AND t.thread_key = m.thread_key
            LEFT JOIN families fa ON fa.id = m.family_id';
        $sqlWhere = ' WHERE ' . implode(' AND ', $where);
        $total = (int) Db::value("SELECT COUNT(*) $from $sqlWhere", $params);
        $rows = Db::all("SELECT m.id, m.folder_id, m.seen, m.answered, m.flagged, m.msg_date, m.from_addr, m.from_name, m.to_addrs, m.subject,
                m.snippet, m.has_att, m.outgoing, m.family_id, m.thread_key, fa.name family_name, fa.legacy_id cs, t.assigned_to, t.status,
                u.name assignee, mf.name folder_name
            $from LEFT JOIN users u ON u.id = t.assigned_to LEFT JOIN mail_folders mf ON mf.id = m.folder_id
            $sqlWhere ORDER BY m.msg_date DESC LIMIT $per OFFSET $offset", $params);
    }
    $syncing = (int) Db::value('SELECT COUNT(*) FROM mail_folders WHERE box_id = ? AND complete = 0', [(int) $box['id']]);
    render('mail/index', [
        'title' => 'Mail · ' . $box['label'], 'boxes' => $boxes, 'box' => $box, 'folders' => $folders, 'folder' => $folder,
        'rows' => $rows, 'total' => $total, 'page' => $page, 'per' => $per, 'q' => $q, 'v' => $v, 'syncing' => $syncing,
    ]);
}

/** GET /mail/m/{id} */
function mail_show(int $id): void
{
    Auth::require();
    $m = mx_msg_or_404($id);
    $box = $m['box'];
    $thread = Db::all('SELECT m.*, f.name folder_name, f.kind folder_kind FROM mail_msgs m JOIN mail_folders f ON f.id = m.folder_id
        WHERE m.box_id = ? AND m.thread_key = ? ORDER BY m.msg_date LIMIT 60', [(int) $box['id'], $m['thread_key']]);
    if (!$thread) {
        $thread = [$m];
    }
    $loaded = [];
    $lastKey = array_key_last($thread);
    foreach ($thread as $k => &$t) {
        $t['box'] = $box;
        $isMain = (int) $t['id'] === $id;
        if ($isMain || $k === $lastKey || !$t['seen'] || count($thread) <= 6) {
            $loaded[(int) $t['id']] = mx_load($t);
        }
        if (!$t['seen']) {
            $t['folder'] = Db::one('SELECT * FROM mail_folders WHERE id = ?', [(int) $t['folder_id']]);
            mx_set_flags($t, 'S');
        }
    }
    unset($t);
    $state = Db::one('SELECT t.*, u.name assignee, d.name done_name FROM mail_threads t LEFT JOIN users u ON u.id = t.assigned_to
        LEFT JOIN users d ON d.id = t.done_by WHERE t.box_id = ? AND t.thread_key = ?', [(int) $box['id'], $m['thread_key']]);
    $famId = 0;
    foreach ($thread as $t) {
        $famId = $famId ?: (int) $t['family_id'];
    }
    $family = $famId ? Db::one('SELECT id, name, legacy_id, email FROM families WHERE id = ?', [$famId]) : null;
    $folders = Db::all('SELECT id, name, kind FROM mail_folders WHERE box_id = ? ORDER BY FIELD(kind, "inbox", "archive", "other", "sent", "drafts", "junk", "trash"), name', [(int) $box['id']]);
    mail_csp_with_frame();
    render('mail/show', [
        'title' => $m['subject'] ?: '(no subject)', 'm' => $m, 'box' => $box, 'thread' => $thread, 'loaded' => $loaded,
        'state' => $state, 'family' => $family, 'folders' => $folders, 'staff' => mail_staff(),
        'types' => function_exists('task_types') ? task_types(false) : ['General'],
    ]);
}

/** GET /mail/m/{id}/body — the email's own HTML, shown in a sandboxed frame with no scripts. */
function mail_body(int $id): void
{
    Auth::require();
    $m = mx_msg_or_404($id);
    $l = mx_load($m);
    $img = (int) input('img', 0) === 1;
    $remote = $img ? ' https: http:' : '';
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: default-src 'none'; img-src data:$remote; style-src 'unsafe-inline'$remote; font-src data:$remote; frame-ancestors 'self'; form-action 'none'; base-uri 'self'");
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');
    if (!$l) {
        echo '<p style="font-family:sans-serif;color:#b42318">This email is no longer in the mailbox (it may have been moved in another mail program).</p>';
        return;
    }
    $html = $l['html'] ?? '<pre style="white-space:pre-wrap;font-family:inherit">' . e((string) $l['plain']) . '</pre>';
    echo mx_clean_html($html, $l);
}

/** GET /mail/m/{id}/att/{n} */
function mail_attachment(int $id, int $n): void
{
    Auth::require();
    $m = mx_msg_or_404($id);
    $l = mx_load($m);
    $p = $l['parts'][$n] ?? null;
    if (!$p) {
        not_found();
    }
    $fn = trim((string) preg_replace('/[\x00-\x1f"\\\\\/]+/', '_', (string) $p['fn'])) ?: 'attachment';
    $data = mx_part_data($p);
    $inline = (int) input('view', 0) === 1 && in_array($p['type'], ['application/pdf', 'image/png', 'image/jpeg', 'image/gif'], true);
    header('Content-Type: ' . ($inline ? $p['type'] : 'application/octet-stream'));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename=\"" . preg_replace('/[^\x20-\x7e]/', '_', $fn) . "\"; filename*=UTF-8''" . rawurlencode($fn));
    header('Content-Length: ' . strlen($data));
    header('Cache-Control: no-store, private');
    header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; object-src 'self'");
    echo $data;
}

/** POST /mail/m/{id}/flag — read / unread / star */
function mail_flag(int $id): void
{
    Auth::require();
    $m = mx_msg_or_404($id);
    match ((string) input('do', '')) {
        'unread' => mx_set_flags($m, '', 'S'),
        'read' => mx_set_flags($m, 'S'),
        'star' => mx_set_flags($m, 'F'),
        'unstar' => mx_set_flags($m, '', 'F'),
        default => null,
    };
    if ((string) input('do') === 'unread') {
        redirect(url('/mail', ['b' => $m['box_id'], 'f' => $m['folder_id']]));
    }
    redirect(mail_back('/mail/m/' . $id));
}

/** POST /mail/m/{id}/move — to=archive|trash|inbox|junk or a folder id */
function mail_move(int $id): void
{
    Auth::require();
    $m = mx_msg_or_404($id);
    $to = (string) input('to', '');
    $dest = ctype_digit($to)
        ? Db::one('SELECT * FROM mail_folders WHERE id = ? AND box_id = ?', [(int) $to, (int) $m['box_id']])
        : (in_array($to, ['archive', 'trash', 'inbox', 'junk'], true) ? mx_special_folder($m['box'], $to) : null);
    if (!$dest) {
        flash('That folder could not be found.', 'bad');
        redirect('/mail/m/' . $id);
    }
    if (!mx_move($m, $dest)) {
        flash('The email could not be moved (it may have been moved in another mail program already).', 'bad');
        redirect('/mail/m/' . $id);
    }
    audit('mail_moved', null, null, ['msg' => $id, 'to' => $dest['name']]);
    if (function_exists('mail_undo_set')) {
        mail_undo_set([[$id, (int) $m['folder_id']]], ($dest['kind'] === 'trash' ? 'Deleted 1 email (moved to Trash)' : 'Moved 1 email to ' . $dest['name']));
    }
    flash('Moved to ' . $dest['name'] . '.');
    redirect(url('/mail', ['b' => $m['box_id'], 'f' => $m['folder_id']]));
}

function mail_thread_upsert(array $m, array $set): void
{
    $cols = array_keys($set);
    Db::run('INSERT INTO mail_threads (box_id, thread_key, ' . implode(', ', $cols) . ') VALUES (?, ?' . str_repeat(', ?', count($cols)) . ')
        ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn($c) => "$c = VALUES($c)", $cols)),
        array_merge([(int) $m['box_id'], $m['thread_key']], array_values($set)));
}

/** POST /mail/m/{id}/assign */
function mail_assign(int $id): void
{
    Auth::require();
    $m = mx_msg_or_404($id);
    $uid = (int) input('user_id', 0);
    $user = $uid ? Db::one('SELECT id, name FROM users WHERE id = ? AND active = 1', [$uid]) : null;
    mail_thread_upsert($m, ['assigned_to' => $user ? (int) $user['id'] : null]);
    audit('mail_assigned', null, null, ['msg' => $id, 'to' => $user['name'] ?? null]);
    flash($user ? 'Assigned to ' . $user['name'] . '.' : 'Unassigned.');
    redirect(mail_back('/mail/m/' . $id));
}

/** POST /mail/m/{id}/done and /reopen */
function mail_done(int $id): void
{
    Auth::require();
    $m = mx_msg_or_404($id);
    mail_thread_upsert($m, ['status' => 'done', 'done_by' => Auth::id(), 'done_at' => date('Y-m-d H:i:s')]);
    flash('Marked as handled.');
    redirect(mail_back(url('/mail', ['b' => $m['box_id'], 'f' => $m['folder_id']])));
}

function mail_reopen(int $id): void
{
    Auth::require();
    $m = mx_msg_or_404($id);
    mail_thread_upsert($m, ['status' => 'open', 'done_by' => null, 'done_at' => null]);
    flash('Re-opened.');
    redirect('/mail/m/' . $id);
}

/** POST /mail/m/{id}/task — make a task from the email (never automatic). */
function mail_task(int $id): void
{
    Auth::require();
    $m = mx_msg_or_404($id);
    $title = trim((string) input('title', ''));
    if ($title === '') {
        flash('Write what the task is.', 'bad');
        redirect('/mail/m/' . $id);
    }
    $famId = (int) Db::value('SELECT family_id FROM mail_msgs WHERE box_id = ? AND thread_key = ? AND family_id IS NOT NULL LIMIT 1', [(int) $m['box_id'], $m['thread_key']]);
    $due = (string) input('due_on', '');
    $assignee = (int) input('assigned_to', 0);
    $taskId = Db::insert('tasks', [
        'title' => mb_substr($title . "\n(Email: https://ops.catalansoccer.com/mail/m/$id)", 0, 2000),
        'board' => mb_substr((string) input('board', 'General') ?: 'General', 0, 60),
        'assigned_to' => $assignee ?: null,
        'due_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) ? $due : null,
        'related_type' => $famId ? 'family' : null,
        'related_id' => $famId ?: null,
        'created_by' => Auth::id(),
    ]);
    mail_thread_upsert($m, ['task_id' => $taskId]);
    audit('task_created', 'task', $taskId, ['from_email' => $id]);
    flash('Task added.');
    redirect('/mail/m/' . $id);
}

/** POST /mail/m/{id}/family — link the conversation to a family by CS number (or unlink). */
function mail_link_family(int $id): void
{
    Auth::require();
    $m = mx_msg_or_404($id);
    $cs = trim((string) input('customer', ''));
    $fid = null;
    if ($cs !== '') {
        $fid = preg_match('/^#\s*(\d+)$/', $cs, $mm)
            ? (int) Db::value('SELECT id FROM families WHERE id = ?', [(int) $mm[1]])
            : (int) Db::value('SELECT id FROM families WHERE legacy_id = ?', [(int) preg_replace('/\D/', '', $cs)]);
        if (!$fid) {
            flash('No customer found for "' . $cs . '". Use their CS number, e.g. CS22545.', 'bad');
            redirect('/mail/m/' . $id);
        }
    }
    Db::run('UPDATE mail_msgs SET family_id = ? WHERE box_id = ? AND thread_key = ?', [$fid, (int) $m['box_id'], $m['thread_key']]);
    if ($fid) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => Auth::id(),
            'body' => 'Email conversation linked to this customer (' . mx_box_address($m['box']) . '): "' . ($m['subject'] ?: '(no subject)')
                . "\"\nOpen in Ops: https://ops.catalansoccer.com/mail/m/" . $id]);
    }
    flash($fid ? 'Linked to the customer (and added to their notes).' : 'Unlinked from the customer.');
    redirect('/mail/m/' . $id);
}

/* ---------------------------------------------------------------- compose & send */

/** Placeholders for templates: parent's first name and children's first names. */
function mail_family_words(?array $family): array
{
    if (!$family) {
        return ['there', 'your child'];
    }
    $words = preg_split('/\s+/', trim((string) $family['name'])) ?: [];
    while ($words && preg_match('/^(mr|mrs|ms|miss|dr|mx)\.?$/i', $words[0])) {
        array_shift($words);
    }
    $first = ucfirst(mb_strtolower((string) ($words[0] ?? '')));
    if ($first === '' || str_contains($first, '@') || preg_match('/\d/', $first)) {
        $first = 'there';
    }
    $kids = array_map(fn($r) => ucfirst(trim((string) $r['first_name'])), Db::all(
        "SELECT first_name FROM children WHERE family_id = ? AND first_name <> '' ORDER BY id DESC LIMIT 2", [(int) $family['id']]));
    $child = count($kids) === 2 ? $kids[0] . ' and ' . $kids[1] : ($kids[0] ?? 'your child');
    return [$first, $child];
}

/** GET /mail/compose */
function mail_compose(): void
{
    Auth::require();
    $boxes = mx_my_boxes();
    if (!$boxes) {
        not_found();
    }
    $box = mx_box_allowed((int) input('b', 0)) ?? $boxes[0];
    $to = (string) input('to', '');
    $cc = '';
    $subject = '';
    $body = '';
    $replyId = 0;
    $fwdId = 0;
    $fwdAtts = [];
    $family = null;
    $sig = trim((string) ($box['signature'] ?? ''));
    if (($rid = (int) input('reply', 0)) || ($fid = (int) input('fwd', 0))) {
        $orig = mx_msg_or_404($rid ?: $fid);
        $box = $orig['box'];
        $sig = trim((string) ($box['signature'] ?? ''));
        $l = mx_load($orig);
        $quoted = $l ? mx_quote_text($l) : '';
        $when = fdate($orig['msg_date'], 'j M Y \a\t H:i');
        $who = $orig['from_name'] ? $orig['from_name'] . ' <' . $orig['from_addr'] . '>' : (string) $orig['from_addr'];
        if ($rid) {
            $replyId = $rid;
            $self = mx_box_address($box);
            if ($orig['outgoing']) {
                $to = (string) $orig['to_addrs'];
            } else {
                $to = $orig['reply_to'] ?: ($orig['from_name'] ? mx_addr_encode((string) $orig['from_addr'], (string) $orig['from_name']) : (string) $orig['from_addr']);
            }
            if ((int) input('all', 0) === 1) {
                $others = array_filter(array_merge(mx_addrs((string) $orig['to_addrs']), mx_addrs((string) $orig['cc_addrs'])),
                    fn($a) => $a[0] !== $self && $a[0] !== strtolower((string) $orig['from_addr']) && !str_contains(strtolower($to), $a[0]));
                $cc = mx_addr_line(array_values($others));
            }
            $subject = preg_match('/^\s*re\s*:/i', (string) $orig['subject']) ? (string) $orig['subject'] : 'Re: ' . $orig['subject'];
            $body = "\n\n" . ($sig !== '' ? $sig . "\n\n" : '') . "On $when, $who wrote:\n"
                . implode("\n", array_map(fn($line) => '> ' . $line, explode("\n", $quoted)));
        } else {
            $fwdId = $fid;
            $subject = preg_match('/^\s*(fw|fwd)\s*:/i', (string) $orig['subject']) ? (string) $orig['subject'] : 'Fwd: ' . $orig['subject'];
            $body = "\n\n" . ($sig !== '' ? $sig . "\n\n" : '') . "---------- Forwarded message ----------\nFrom: $who\nDate: $when\nSubject: "
                . $orig['subject'] . "\nTo: " . $orig['to_addrs'] . "\n\n" . $quoted;
            foreach (($l['atts'] ?? []) as $i => $p) {
                $fwdAtts[$i] = $p['fn'];
            }
        }
        $famId = (int) Db::value('SELECT family_id FROM mail_msgs WHERE box_id = ? AND thread_key = ? AND family_id IS NOT NULL LIMIT 1', [(int) $box['id'], $orig['thread_key']]);
        $family = $famId ? Db::one('SELECT id, name, email, email2, legacy_id FROM families WHERE id = ?', [$famId]) : null;
    } else {
        if ($famIn = (int) input('family', 0)) {
            $family = Db::one('SELECT id, name, email, email2, legacy_id FROM families WHERE id = ?', [$famIn]);
            if ($family && $to === '') {
                $to = (string) (filter_var(trim((string) $family['email']), FILTER_VALIDATE_EMAIL) ? trim((string) $family['email']) : trim((string) $family['email2']));
            }
        }
        $body = $sig !== '' ? "\n\n" . $sig : '';
    }
    if ((int) input('draft', 0) === 1 && !empty($_SESSION['mail_draft'])) {
        $d = $_SESSION['mail_draft'];
        [$to, $cc, $subject, $body] = [$d['to'], $d['cc'], $d['subject'], $d['body']];
        $bcc = $d['bcc'];
    }
    [$parent, $child] = mail_family_words($family);
    render('mail/compose', [
        'title' => $replyId ? 'Reply' : ($fwdId ? 'Forward' : 'New email'), 'boxes' => $boxes, 'box' => $box,
        'to' => $to, 'cc' => $cc, 'bcc' => $bcc ?? '', 'subject' => $subject, 'body' => $body, 'replyId' => $replyId, 'fwdId' => $fwdId,
        'fwdAtts' => $fwdAtts, 'family' => $family, 'parent' => $parent, 'child' => $child,
        'aiOn' => $replyId && function_exists('mdraft_on') && mdraft_on(), 'aiAuto' => (int) input('ai', 0) === 1,
        'templates' => Db::all('SELECT id, name, subject, body FROM mail_templates ORDER BY sort, name'),
    ]);
}

/** POST /mail/send */
function mail_send(): void
{
    Auth::require();
    $box = mx_box_allowed((int) input('box_id', 0)) ?? not_found();
    $back = url('/mail/compose', ['b' => (int) $box['id'], 'reply' => (int) input('reply_id', 0) ?: null, 'fwd' => (int) input('fwd_id', 0) ?: null,
        'family' => (int) input('family_id', 0) ?: null]);
    $to = mx_addrs((string) input('to', ''));
    $cc = mx_addrs((string) input('cc', ''));
    $bcc = mx_addrs((string) input('bcc', ''));
    $subject = trim(str_replace(["\r", "\n"], ' ', (string) input('subject', '')));
    $text = (string) ($_POST['body'] ?? '');
    $_SESSION['mail_draft'] = ['to' => (string) input('to', ''), 'cc' => (string) input('cc', ''), 'bcc' => (string) input('bcc', ''), 'subject' => $subject, 'body' => $text];
    if (!$to && !$cc && !$bcc) {
        flash('Add at least one email address to send to.', 'bad');
        redirect($back . '&draft=1');
    }
    if (count($to) + count($cc) + count($bcc) > 50) {
        flash('That is a lot of people: send to 50 addresses or fewer.', 'bad');
        redirect($back . '&draft=1');
    }
    $reply = null;
    $refs = [];
    if ($rid = (int) input('reply_id', 0)) {
        $reply = mx_msg_or_404($rid);
        if ((int) $reply['box_id'] !== (int) $box['id']) {
            $reply = null;
        } else {
            $l = mx_load($reply);
            $refs = $l ? mx_msgids(implode(' ', $l['h']['references'] ?? [])) : [];
        }
    }
    // attachments: uploaded files + (when forwarding) the original's attachments that were ticked
    $att = [];
    $totalSize = 0;
    $files = $_FILES['files'] ?? null;
    if ($files && is_array($files['name'])) {
        foreach ($files['name'] as $i => $name) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($files['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($files['tmp_name'][$i])) {
                flash('An attachment did not upload (it may be too big). Try again.', 'bad');
                redirect($back . '&draft=1');
            }
            $data = (string) file_get_contents($files['tmp_name'][$i]);
            $totalSize += strlen($data);
            $type = function_exists('mime_content_type') ? (string) @mime_content_type($files['tmp_name'][$i]) : 'application/octet-stream';
            $att[] = [basename((string) $name), $type ?: 'application/octet-stream', $data];
        }
    }
    if (($fid = (int) input('fwd_id', 0)) && ($keep = (array) ($_POST['fwd_att'] ?? []))) {
        $orig = mx_msg_or_404($fid);
        $l = mx_load($orig);
        foreach ($keep as $i) {
            if ($l && isset($l['atts'][(int) $i])) {
                $p = $l['atts'][(int) $i];
                $data = mx_part_data($p);
                $totalSize += strlen($data);
                $att[] = [$p['fn'], $p['type'], $data];
            }
        }
    }
    if ($totalSize > 20 * 1024 * 1024) {
        flash('Attachments add up to more than 20 MB: too big to email.', 'bad');
        redirect($back . '&draft=1');
    }
    if ($subject === '') {
        $subject = '(no subject)';
    }
    // Don't send the same email twice by a double click
    $sig = md5((int) $box['id'] . '|' . strtolower((string) input('to', '')) . '|' . $subject . '|' . $text);
    if (($_SESSION['mail_last_sig'] ?? '') === $sig && time() - (int) ($_SESSION['mail_last_at'] ?? 0) < 60) {
        flash('That email was already sent a moment ago.', 'warn');
        redirect('/mail?b=' . (int) $box['id']);
    }
    [$ok, $err, $msgid, $raw] = mx_send($box, $to, $cc, $bcc, $subject, $text, $att, $reply, $refs);
    if (!$ok) {
        flash((string) $err, 'bad');
        redirect($back . '&draft=1');
    }
    $_SESSION['mail_last_sig'] = $sig;
    $_SESSION['mail_last_at'] = time();
    unset($_SESSION['mail_draft']);
    $sentId = mx_store_sent($box, (string) $raw);
    $familyId = (int) input('family_id', 0) ?: null;
    if ($sentId) {
        $row = Db::one('SELECT * FROM mail_msgs WHERE id = ?', [$sentId]);
        if ($reply && $row && $row['thread_key'] !== $reply['thread_key']) {
            Db::run('UPDATE mail_msgs SET thread_key = ? WHERE id = ?', [$reply['thread_key'], $sentId]);
        }
        if ($familyId && $row && !$row['family_id']) {
            Db::run('UPDATE mail_msgs SET family_id = ? WHERE id = ?', [$familyId, $sentId]);
        }
        $familyId = $familyId ?: ($row['family_id'] ?? null);
    }
    if ($reply) {
        mx_set_flags($reply, 'RS');
        $state = Db::one('SELECT assigned_to FROM mail_threads WHERE box_id = ? AND thread_key = ?', [(int) $box['id'], $reply['thread_key']]);
        // Replying counts as handling it (a new email from the customer opens it again)
        mail_thread_upsert($reply, ['assigned_to' => (int) ($state['assigned_to'] ?? 0) ?: Auth::id(), 'status' => 'done', 'done_by' => Auth::id(), 'done_at' => date('Y-m-d H:i:s')]);
    }
    $toLine = mx_addr_line(array_merge($to, $cc));
    Db::insert('mail_sent_log', ['box_id' => (int) $box['id'], 'user_id' => Auth::id(), 'to_addrs' => $toLine, 'subject' => mb_substr($subject, 0, 250),
        'family_id' => $familyId, 'message_id' => $msgid, 'reply_to_msg' => $reply['id'] ?? null]);
    if ($familyId) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $familyId, 'user_id' => Auth::id(),
            'body' => mb_substr('Email sent from ' . mx_box_address($box) . ' to ' . $toLine . ': "' . $subject . '"'
                . (function_exists('mail_note_text') ? mail_note_text($text, $sentId) : ''), 0, 5000)]);
    }
    if (($draftId = (int) input('ai_draft_id', 0)) && function_exists('mdraft_mark_used')) {
        mdraft_mark_used($draftId, $sentId ?: null);
    }
    audit('mail_sent', $familyId ? 'family' : null, $familyId ? (int) $familyId : null, ['from' => mx_box_address($box), 'to' => $toLine] + ($draftId ? ['ai_draft' => $draftId] : []));
    flash('Email sent to ' . $toLine . '.');
    $after = (string) input('after', '');
    redirect($after !== '' && str_starts_with($after, '/') && !str_starts_with($after, '//') ? $after : ($reply ? '/mail/m/' . (int) $reply['id'] : '/mail?b=' . (int) $box['id']));
}

/* ---------------------------------------------------------------- settings & templates */

/** GET /mail/settings */
function mail_settings(): void
{
    Auth::require();
    mx_tables();
    $boxes = Auth::isAdmin()
        ? Db::all('SELECT b.*, u.name owner_name FROM mail_boxes b LEFT JOIN users u ON u.id = b.owner_user_id ORDER BY b.shared DESC, b.sort')
        : Db::all('SELECT b.*, u.name owner_name FROM mail_boxes b LEFT JOIN users u ON u.id = b.owner_user_id WHERE b.owner_user_id = ? ORDER BY b.sort', [(int) Auth::id()]);
    foreach ($boxes as &$b) {
        $b['stats'] = Db::one('SELECT COUNT(*) folders, SUM(total) msgs, SUM(complete = 0) pending, MAX(scanned_at) scanned FROM mail_folders WHERE box_id = ?', [(int) $b['id']]);
    }
    unset($b);
    render('mail/settings', ['title' => 'Mail settings', 'boxes' => $boxes, 'staff' => mail_staff(),
        'templates' => Db::all('SELECT * FROM mail_templates ORDER BY sort, name'),
        'ai' => function_exists('mdraft_settings_data') ? mdraft_settings_data() : null]);
}

/** POST /mail/settings/box/{id} — admins change anything; a personal box's owner can change its name and signature. */
function mail_settings_box(int $id): void
{
    Auth::require();
    mx_tables();
    $b = Db::one('SELECT * FROM mail_boxes WHERE id = ?', [$id]) ?? not_found();
    $admin = Auth::isAdmin();
    if (!$admin && (int) $b['owner_user_id'] !== (int) Auth::id()) {
        http_response_code(403);
        exit('Only admins can do that.');
    }
    $set = [
        'from_name' => mb_substr(trim((string) input('from_name', '')), 0, 120) ?: null,
        'signature' => mb_substr(str_replace("\r", '', (string) ($_POST['signature'] ?? '')), 0, 4000),
    ];
    if ($admin) {
        $set['label'] = mb_substr(trim((string) input('label', $b['label'])), 0, 80) ?: $b['label'];
        $set['shared'] = (int) input('shared', 0) === 1 ? 1 : 0;
        $set['owner_user_id'] = (int) input('owner_user_id', 0) ?: null;
        $set['active'] = (int) input('active', 0) === 1 ? 1 : 0;
    }
    Db::run('UPDATE mail_boxes SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($set))) . ' WHERE id = ?', array_merge(array_values($set), [$id]));
    audit('mail_box_saved', null, null, ['box' => $b['local']]);
    flash('Saved ' . $b['local'] . '@' . MX_DOMAIN . '.');
    redirect('/mail/settings');
}

/** POST /mail/settings/add — admins add another mailbox that exists in cPanel. */
function mail_settings_add(): void
{
    Auth::requireAdmin();
    mx_tables();
    $local = strtolower(trim((string) preg_replace('/@.*$/', '', (string) input('local', ''))));
    if (!preg_match('/^[a-z0-9._-]{1,64}$/', $local) || !is_dir(MX_ROOT . '/' . $local . '/cur')) {
        flash('There is no mailbox called ' . $local . '@' . MX_DOMAIN . ' on the server.', 'bad');
        redirect('/mail/settings');
    }
    Db::run('INSERT IGNORE INTO mail_boxes (local, label, shared, from_name, signature, sort) VALUES (?, ?, 1, ?, ?, 99)',
        [$local, ucfirst($local), 'Catalan Soccer', "Thanks,\nThe Catalan Soccer team"]);
    flash('Added ' . $local . '@' . MX_DOMAIN . '. Its emails will appear over the next few minutes.');
    redirect('/mail/settings');
}

/** POST /mail/sync — "Check for new mail now" */
function mail_sync_now(): void
{
    Auth::require();
    $r = mx_sync(25, 1500, ((int) input('b', 0)) ?: null);
    flash(!empty($r['busy']) ? 'Mail is already being checked: refresh in a minute.' : 'Checked for new mail (' . (int) $r['parsed'] . ' new).');
    redirect(mail_back('/mail'));
}

/** POST /mail/older — look for the search words in emails older than 12 months in the current folder */
function mail_search_older(): void
{
    Auth::require();
    $box = mx_box_allowed((int) input('b', 0)) ?? not_found();
    $q = trim((string) input('q', ''));
    $folders = Db::all('SELECT * FROM mail_folders WHERE box_id = ? ORDER BY FIELD(kind, "inbox", "sent", "archive", "other", "trash", "junk", "drafts")', [(int) $box['id']]);
    $found = 0;
    $deadline = time() + 40;
    foreach ($folders as $f) {
        if (time() >= $deadline) {
            break;
        }
        $found += mx_search_older($box, $f, $q, max(1, $deadline - time()));
    }
    flash($found ? "Found $found older email" . ($found === 1 ? '' : 's') . ' (they now show in the search).' : 'No older emails found with "' . $q . '" in the subject, sender or recipient.');
    redirect(url('/mail', ['b' => $box['id'], 'q' => $q]));
}

/** POST /mail/templates (new) and /mail/templates/{id} (save or delete) — any staff member. */
function mail_template_save(int $id = 0): void
{
    Auth::require();
    mx_tables();
    if ((string) input('delete', '') === '1' && $id) {
        Db::run('DELETE FROM mail_templates WHERE id = ?', [$id]);
        flash('Template deleted.');
        redirect('/mail/settings#templates');
    }
    $name = mb_substr(trim((string) input('name', '')), 0, 120);
    $body = str_replace("\r", '', (string) ($_POST['body'] ?? ''));
    if ($name === '' || trim($body) === '') {
        flash('A template needs a name and some wording.', 'bad');
        redirect('/mail/settings#templates');
    }
    $row = ['name' => $name, 'subject' => mb_substr(trim((string) input('subject', '')), 0, 250), 'body' => $body,
        'sort' => (int) input('sort', 0), 'updated_by' => Auth::id()];
    if ($id) {
        Db::run('UPDATE mail_templates SET name = ?, subject = ?, body = ?, sort = ?, updated_by = ? WHERE id = ?', array_merge(array_values($row), [$id]));
    } else {
        Db::insert('mail_templates', $row);
    }
    flash('Template saved.');
    redirect('/mail/settings#templates');
}

function mail_template_update(int $id): void
{
    mail_template_save($id);
}

function mail_template_create(): void
{
    mail_template_save(0);
}

/* ---------------------------------------------------------------- family page */

/** Family page → Comms: the family's emails in the mailboxes this person can open. */
function mail_family_panel(array $family): string
{
    try {
        $boxes = mx_my_boxes();
    } catch (Throwable $ex) {
        error_log('mail panel: ' . $ex->getMessage());
        return '';
    }
    if (!$boxes) {
        return '';
    }
    $ids = implode(',', array_map(fn($b) => (int) $b['id'], $boxes));
    $rows = Db::all("SELECT m.id, m.msg_date, m.subject, m.snippet, m.outgoing, m.from_name, m.from_addr, m.to_addrs, m.seen, m.has_att, b.label box
        FROM mail_msgs m JOIN mail_boxes b ON b.id = m.box_id WHERE m.family_id = ? AND m.box_id IN ($ids)
        ORDER BY m.msg_date DESC LIMIT 25", [(int) $family['id']]);
    ob_start();
    require APP_ROOT . '/views/mail/_family.php';
    return (string) ob_get_clean();
}

/** Unread count for the top menu (inboxes this person can open), cached for a minute. */
function mail_nav_unread(): int
{
    if (isset($_SESSION['mail_unread'], $_SESSION['mail_unread_at']) && time() - (int) $_SESSION['mail_unread_at'] < 60) {
        return (int) $_SESSION['mail_unread'];
    }
    try {
        $ids = implode(',', array_map(fn($b) => (int) $b['id'], mx_my_boxes())) ?: '0';
        $n = (int) Db::value("SELECT COALESCE(SUM(unread), 0) FROM mail_folders WHERE kind = 'inbox' AND box_id IN ($ids)");
    } catch (Throwable) {
        $n = 0;
    }
    $_SESSION['mail_unread'] = $n;
    $_SESSION['mail_unread_at'] = time();
    return $n;
}

/** Is this family note about an email (sent, received or linked)? Those go on the Emails tab, not the Comms feed (16 Nov 2026). */
function family_note_is_email(array $n): bool
{
    $b = ltrim((string) ($n['body'] ?? ''));
    return ($n['author'] ?? $n['author_name'] ?? '') === 'Email'
        || str_starts_with($b, 'Email sent from ') || str_starts_with($b, 'Email received at ') || str_starts_with($b, 'Email conversation linked');
}
