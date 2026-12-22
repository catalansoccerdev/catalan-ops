<?php
declare(strict_types=1);

/*
 * Text messages through Esendex (20 Oct 2026).
 * First use: "we tried to call you" texts, bulk-sent from the Families list (With ticked… → Send "we tried to call" text).
 * Settings (Admin → SMS): Esendex username, API password, account reference (EX…), sender name, message wording.
 */

const SMS_TRIED_DEFAULT = 'Hi {parent}, we tried to call you about football classes for {child}. Call or WhatsApp us on 07378 342588, or reply to this text, and we\'ll get you booked in.';

/** UK mobile in international format (447…), or '' if it isn't a mobile number. */
function sms_mobile(?string $phone): string
{
    $d = preg_replace('/\D/', '', (string) $phone);
    if (str_starts_with($d, '0044')) {
        $d = substr($d, 2);
    }
    if (strlen($d) === 11 && str_starts_with($d, '07')) {
        return '44' . substr($d, 1);
    }
    if (strlen($d) === 12 && str_starts_with($d, '447')) {
        return $d;
    }
    if (strlen($d) === 10 && str_starts_with($d, '7')) {
        return '44' . $d;
    }
    return '';
}

function sms_ready(): bool
{
    return bk_get('esendex_pass') !== '' && bk_get('esendex_account') !== '';
}

/** Texts needed for one message: 160 characters is one, longer messages go in 153-character parts. */
function sms_parts(string $body): int
{
    $n = mb_strlen($body);
    return $n <= 160 ? 1 : (int) ceil($n / 153);
}

/**
 * Send messages through Esendex's current API (api.esendex.co.uk/v2/messages, X-API-Key from the Esendex portal → Developer Tools).
 * $messages = [['to' => '447…', 'body' => '…'], …]. Each message is sent on its own because each one is personalised.
 * Returns ['ok' => bool, 'error' => string, 'sent' => int].
 */
function sms_send(array $messages): array
{
    if (ops_is_test()) { // the test copy never texts anyone (src/helpers.php)
        foreach ($messages as $m) {
            ops_test_outbox('sms', (string) ($m['to'] ?? ''), mb_substr((string) ($m['body'] ?? ''), 0, 60), (string) ($m['body'] ?? ''));
        }
        return ['ok' => true, 'sent' => count($messages), 'error' => '', 'test' => true];
    }
    if (!sms_ready()) {
        return ['ok' => false, 'error' => 'Esendex is not set up yet (Admin → SMS).', 'sent' => 0];
    }
    $sent = 0;
    $from = bk_get('sms_from');
    foreach ($messages as $m) {
        $payload = [
            'accountReference' => bk_get('esendex_account'),
            'channel' => 'SMS',
            'messageType' => 'CustomerSupport',
            'body' => ['text' => $m['body']],
            'recipients' => [['msisdn' => $m['to']]],
        ];
        if ($from !== '') {
            $payload['from'] = $from;
        }
        $ch = curl_init('https://api.esendex.co.uk/v2/messages');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-API-Key' . ': ' . bk_get('esendex_pass')],
        ]);
        $res = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($code >= 200 && $code < 300) {
            $sent++;
            continue;
        }
        $j = json_decode($res, true);
        $msg = $err !== '' ? $err : (string) ($j['errors'][0]['errorMessage'] ?? $j['errorMessage'] ?? $j[0]['errorMessage'] ?? trim(strip_tags($res)));
        error_log("esendex: HTTP $code $msg");
        bk_set('sms_last_error', date('Y-m-d H:i') . ' HTTP ' . $code . ': ' . mb_substr($msg, 0, 200));
        return ['ok' => false, 'error' => 'Esendex said: ' . ($code ? "HTTP $code " : '') . mb_substr($msg, 0, 200), 'sent' => $sent];
    }
    return ['ok' => true, 'error' => '', 'sent' => $sent];
}

/** Who would get the "we tried to call" text, with their message. */
function sms_tried_list(array $ids, string $template): array
{
    $send = [];
    $skip = [];
    if (!$ids) {
        return [$send, $skip];
    }
    $in = implode(',', array_map('intval', $ids));
    foreach (Db::all("SELECT id, name, phone, phone2 FROM families WHERE id IN ($in) ORDER BY name") as $f) {
        $to = sms_mobile($f['phone']) ?: sms_mobile($f['phone2']);
        if ($to === '') {
            $skip[] = $f;
            continue;
        }
        // Children on the account: new enquiries (Pending Player) first, then the rest; up to two names.
        $kids = array_values(array_filter(array_map(fn($r) => ucfirst(trim((string) $r['first_name'])), Db::all(
            "SELECT first_name FROM children WHERE family_id = ? AND first_name <> ''
             ORDER BY status = 'Pending Player' DESC, id DESC LIMIT 2",
            [$f['id']]
        ))));
        $child = count($kids) === 2 ? $kids[0] . ' and ' . $kids[1] : ($kids[0] ?? '');
        // Parent's first name from the account name, skipping titles like Mr/Mrs.
        $words = preg_split('/\s+/', trim((string) $f['name'])) ?: [];
        while ($words && preg_match('/^(mr|mrs|ms|miss|dr|mx)\.?$/i', $words[0])) {
            array_shift($words);
        }
        $first = ucfirst(mb_strtolower((string) ($words[0] ?? '')));
        $tpl = $template;
        if ($child === '') {
            $tpl = str_replace([' for {child}', ' about {child}'], '', $tpl); // no child on the account: drop that part
        }
        if ($first === '' || str_contains($first, '@') || preg_match('/\d/', $first)) {
            $tpl = str_replace('Hi {parent},', 'Hi,', $tpl);
        }
        $body = strtr($tpl, ['{parent}' => $first !== '' ? $first : 'there', '{child}' => $child !== '' ? $child : 'your child']);
        $send[] = ['id' => (int) $f['id'], 'name' => $f['name'], 'to' => $to, 'body' => $body];
    }
    return [$send, $skip];
}

/** Where to go after sending: back to the family page when sent from there, otherwise the Families list. */
function sms_back(): string
{
    $b = (string) input('back', '');
    // 18 Nov 2026: also back to the DD file (texting ticked families from its "Left out" list)
    // 23 Nov 2026: and back to a class / the Classes list (Text this class)
    return (str_starts_with($b, '/families/') || str_starts_with($b, '/invoices/dd-export') || str_starts_with($b, '/classes')) && !str_starts_with($b, '//') ? $b : '/families';
}

/** From the Families bulk bar: show who will be texted and the message, before anything is sent. */
function sms_tried_confirm(array $ids, string $back): never
{
    $template = sms_tried_text();
    [$send, $skip] = sms_tried_list($ids, $template);
    render('families/sms_confirm', ['ids' => $ids, 'send' => $send, 'skip' => $skip, 'template' => $template,
        'ready' => sms_ready(), 'back' => $back, 'title' => 'Send "we tried to call" text']);
    exit;
}

/** POST /sms/tried — send the texts. */
function sms_tried_send(): void
{
    Auth::require();
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) input('ids', [])))));
    $template = mb_substr(trim((string) input('template', '')), 0, 255) ?: sms_tried_text();
    [$send] = sms_tried_list($ids, $template);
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
                'body' => 'Text sent (we tried to call) to ' . $s['to'] . ': "' . $s['body'] . '"']);
            $sent++;
        }
        if (!$r['ok']) {
            $error = $r['error'];
            break;
        }
    }
    audit('sms_tried_call', null, null, ['sent' => $sent, 'asked' => count($send), 'error' => $error]);
    if ($error !== '') {
        flash(($sent ? "Sent $sent, then stopped. " : 'Nothing sent. ') . $error, 'bad');
    } else {
        flash("Sent $sent \"we tried to call\" " . ($sent === 1 ? 'text' : 'texts') . '. A note is on each family.');
    }
    redirect(sms_back());
}

/** GET /admin/sms */
function admin_sms(): void
{
    Auth::requireAdmin();
    render('admin/sms', [
        'user' => bk_get('esendex_user'),
        'hasPass' => bk_get('esendex_pass') !== '',
        'account' => bk_get('esendex_account'),
        'from' => bk_get('sms_from'),
        'tried' => sms_tried_text(),
        'last' => bk_get('sms_last_test'),
        'lastError' => bk_get('sms_last_error'),
        'title' => 'SMS (Esendex)',
    ]);
}

/** POST /admin/sms — save settings, or send a test text. */
function admin_sms_save(): void
{
    Auth::requireAdmin();
    if (input('action') === 'test') {
        $to = sms_mobile((string) input('test_to', ''));
        if ($to === '') {
            flash('Enter a UK mobile number for the test.', 'bad');
            redirect('/admin/sms');
        }
        $r = sms_send([['to' => $to, 'body' => 'Test text from Catalan Ops. If you got this, texts are working.']]);
        bk_set('sms_last_test', date('Y-m-d H:i') . ($r['ok'] ? ' OK' : ' failed'));
        $r['ok'] ? flash('Test text sent to ' . $to . '.') : flash($r['error'], 'bad');
        redirect('/admin/sms');
    }
    bk_set('esendex_user', mb_substr(trim((string) input('esendex_user', '')), 0, 190));
    $pass = trim((string) input('esendex_pass', ''));
    if ($pass !== '') {
        bk_set('esendex_pass', mb_substr($pass, 0, 190));
    }
    bk_set('esendex_account', strtoupper(mb_substr(trim((string) input('esendex_account', '')), 0, 20)));
    bk_set('sms_from', mb_substr(preg_replace('/[^A-Za-z0-9 ]/', '', (string) input('sms_from', '')), 0, 11));
    $tried = trim((string) input('sms_tried_text', ''));
    bk_set('sms_tried_text', $tried !== '' ? mb_substr($tried, 0, 255) : SMS_TRIED_DEFAULT);
    sms_templates_table();
    Db::run("UPDATE sms_templates SET body = ? WHERE slug = 'tried'", [bk_get('sms_tried_text', SMS_TRIED_DEFAULT)]);
    flash('SMS settings saved.');
    redirect('/admin/sms');
}