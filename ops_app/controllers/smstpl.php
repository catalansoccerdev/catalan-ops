<?php
declare(strict_types=1);

/*
 * Text templates and "Send a text" (23 Oct 2026). Families list → tick families → With ticked… → Send a text… → Go
 * opens the text screen: pick a saved template (or write your own), check the preview, send. Any message can be saved
 * as a new template. Templates are managed on /sms/templates. {parent} and {child} are filled in for each family.
 */

const SMS_MAX = 612; // 4 text credits

function sms_templates_table(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    Db::run("CREATE TABLE IF NOT EXISTS sms_templates (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        body TEXT NOT NULL,
        slug VARCHAR(20) NULL,
        sort INT NOT NULL DEFAULT 0,
        created_by INT UNSIGNED NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_sms_slug (slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!(int) Db::value('SELECT COUNT(*) FROM sms_templates')) {
        $seed = [
            ['We tried to call you', bk_get('sms_tried_text', SMS_TRIED_DEFAULT), 'tried'],
            ['Expect a call today', "Hi {parent}, just to let you know someone from the Catalan Soccer memberships team will be giving you a call today. Speak soon!", null],
            ['Outstanding balance', "Hi {parent}, please give Catalan Soccer a call on 07378 342588 to discuss an outstanding balance on your account. Thank you.", null],
        ];
        foreach ($seed as $i => [$n, $b, $s]) {
            Db::insert('sms_templates', ['name' => $n, 'body' => $b, 'slug' => $s, 'sort' => $i + 1]);
        }
    }
    $ready = true;
}

function sms_templates(): array
{
    sms_templates_table();
    return Db::all('SELECT * FROM sms_templates ORDER BY sort, name');
}

/** The "we tried to call" wording (used by the button on a family page too). */
function sms_tried_text(): string
{
    sms_templates_table();
    $b = Db::value("SELECT body FROM sms_templates WHERE slug = 'tried'");
    return $b !== null && trim((string) $b) !== '' ? (string) $b : bk_get('sms_tried_text', SMS_TRIED_DEFAULT);
}

/** Show the text screen for these families. */
function sms_compose(array $ids, string $back, ?string $body = null, int $templateId = 0): never
{
    // 23 Nov 2026: the automatic texts (card failed, DD chase, enquiry reply) aren't offered for bulk texts
    $templates = array_values(array_filter(sms_templates(), fn ($t) => stripos((string) $t['name'], '(automatic)') === false));
    if ($body === null) {
        $t = $templates[0] ?? null;
        foreach ($templates as $x) {
            if ((int) $x['id'] === $templateId) {
                $t = $x;
            }
        }
        $body = $t ? (string) $t['body'] : '';
        $templateId = $t ? (int) $t['id'] : 0;
    }
    [$send, $skip] = $body !== '' ? sms_tried_list($ids, $body) : sms_tried_list($ids, '{parent}');
    if ($body === '') {
        $send = array_map(fn($s) => ['body' => ''] + $s, $send);
    }
    render('families/sms_compose', ['ids' => $ids, 'send' => $send, 'skip' => $skip, 'body' => $body, 'templateId' => $templateId,
        'templates' => $templates, 'ready' => sms_ready(), 'back' => $back, 'title' => 'Send a text']);
    exit;
}

function sms_post_ids(): array
{
    return array_values(array_unique(array_filter(array_map('intval', (array) input('ids', [])))));
}

/** POST /sms/compose — refresh the preview after changing the wording. */
function sms_compose_post(): void
{
    Auth::require();
    $ids = sms_post_ids();
    if (!$ids) {
        flash('Tick at least one family first.', 'bad');
        redirect(sms_back());
    }
    sms_compose($ids, sms_back(), mb_substr(trim((string) input('body', '')), 0, SMS_MAX), (int) input('template_id', 0));
}

/** POST /sms/send — send the texts (and save the wording as a new template if asked). */
function sms_send_bulk(): void
{
    Auth::require();
    $ids = sms_post_ids();
    $body = mb_substr(trim((string) input('body', '')), 0, SMS_MAX);
    if (!$ids || $body === '') {
        flash($ids ? 'Write the message first.' : 'Tick at least one family first.', 'bad');
        $ids ? sms_compose($ids, sms_back(), $body, (int) input('template_id', 0)) : redirect(sms_back());
    }
    $label = 'own message';
    $tpl = (int) input('template_id', 0) ? Db::one('SELECT * FROM sms_templates WHERE id = ?', [(int) input('template_id', 0)]) : null;
    if ($tpl && trim((string) $tpl['body']) === $body) {
        $label = $tpl['name'];
    }
    $newName = mb_substr(trim((string) input('save_as', '')), 0, 80);
    if (input('save_template') === '1' && $newName !== '') {
        sms_templates_table();
        Db::insert('sms_templates', ['name' => $newName, 'body' => $body, 'sort' => 100, 'created_by' => Auth::id()]);
        $label = $newName;
    }
    [$send] = sms_tried_list($ids, $body);
    if (!$send) {
        flash('Nobody to text: none of them has a mobile number.', 'bad');
        redirect(sms_back());
    }
    $sent = 0;
    $error = '';
    foreach (array_chunk($send, 50) as $chunk) {
        $r = sms_send(array_map(fn($s) => ['to' => $s['to'], 'body' => $s['body']], $chunk));
        foreach (array_slice($chunk, 0, $r['sent']) as $s) {
            Db::insert('notes', ['related_type' => 'family', 'related_id' => $s['id'], 'user_id' => Auth::id(),
                'body' => 'Text sent (' . $label . ') to ' . $s['to'] . ': "' . $s['body'] . '"']);
            $sent++;
        }
        if (!$r['ok']) {
            $error = $r['error'];
            break;
        }
    }
    audit('sms_bulk', null, null, ['sent' => $sent, 'asked' => count($send), 'template' => $label, 'error' => $error]);
    if ($error !== '') {
        flash(($sent ? "Sent $sent, then stopped. " : 'Nothing sent. ') . $error, 'bad');
    } else {
        flash("Sent $sent " . ($sent === 1 ? 'text' : 'texts') . " ($label). A note is on each family."
            . ($newName !== '' && input('save_template') === '1' ? " Saved as a new template: $newName." : ''));
    }
    redirect(sms_back());
}

/** GET /sms/templates */
function sms_templates_page(): void
{
    Auth::require();
    render('families/sms_templates', ['templates' => sms_templates(), 'title' => 'Text templates']);
}

/** POST /sms/templates — add, change or delete a template. */
function sms_templates_save(): void
{
    Auth::require();
    sms_templates_table();
    $id = (int) input('id', 0);
    $name = mb_substr(trim((string) input('name', '')), 0, 80);
    $body = mb_substr(trim((string) input('body', '')), 0, SMS_MAX);
    if (input('action') === 'delete' && $id) {
        $slug = Db::value('SELECT slug FROM sms_templates WHERE id = ?', [$id]);
        if ($slug === 'tried') {
            flash('The "we tried to call" template is used by the button on family pages, so it can be changed but not deleted.', 'bad');
        } else {
            Db::run('DELETE FROM sms_templates WHERE id = ?', [$id]);
            flash('Template deleted.');
        }
        redirect('/sms/templates');
    }
    if ($name === '' || $body === '') {
        flash('A template needs a name and a message.', 'bad');
        redirect('/sms/templates');
    }
    if ($id) {
        Db::run('UPDATE sms_templates SET name = ?, body = ? WHERE id = ?', [$name, $body, $id]);
        if (Db::value('SELECT slug FROM sms_templates WHERE id = ?', [$id]) === 'tried') {
            bk_set('sms_tried_text', mb_substr($body, 0, 255));
        }
        flash("Template \"$name\" saved.");
    } else {
        Db::insert('sms_templates', ['name' => $name, 'body' => $body, 'sort' => 100, 'created_by' => Auth::id()]);
        flash("Template \"$name\" added.");
    }
    redirect('/sms/templates');
}
