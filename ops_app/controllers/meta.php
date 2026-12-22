<?php
declare(strict_types=1);

/*
 * Meta (Facebook / Instagram) Lead Ads → Ops.
 * Meta calls /api/meta-leads the moment someone submits an instant form. We check the signature,
 * fetch the lead from the Graph API and treat it like a website enquiry: new family + child (or a note
 * on the existing family), tagged META, with a task on the Web enquiries board.
 * Every lead is logged in web_enquiries (form_type 'Meta Ads', meta_lead_id unique) so it is never added twice.
 */

const META_FORM_TYPE = 'Meta Ads';

function meta_version(): string
{
    return bk_get('meta_graph_version', 'v24.0');
}

function meta_verify_token(): string
{
    $t = bk_get('meta_verify_token');
    if ($t === '') {
        $t = bin2hex(random_bytes(16));
        bk_set('meta_verify_token', $t);
    }
    return $t;
}

function meta_callback_url(): string
{
    return 'https://' . ($_SERVER['HTTP_HOST'] ?? 'ops.catalansoccer.com') . '/api/meta-leads';
}

/** Call the Graph API. $path is relative ("123/leads") or a full paging URL. */
function meta_api(string $method, string $path, array $params = [], ?string $token = null): array
{
    if (ops_is_test()) {
        throw new RuntimeException('Meta is switched off on the test copy.');
    }
    $token ??= bk_get('meta_page_token');
    if ($token === '') {
        throw new RuntimeException('Meta is not connected yet (Admin → Meta leads).');
    }
    $url = str_starts_with($path, 'https://') ? $path : 'https://graph.facebook.com/' . meta_version() . '/' . ltrim($path, '/');
    if (!str_contains($url, 'access_token=')) {
        $params['access_token'] = $token;
    }
    $ch = curl_init($method === 'GET' && $params ? $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params) : $url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CUSTOMREQUEST => $method]);
    if ($method !== 'GET') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    }
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        throw new RuntimeException('Could not reach Meta: ' . $err);
    }
    $j = json_decode((string) $body, true) ?: [];
    if ($code >= 400 || isset($j['error'])) {
        throw new RuntimeException('Meta: ' . ($j['error']['message'] ?? "error $code"));
    }
    return $j;
}

/* ---------- Webhook ---------- */

/** GET /api/meta-leads – Meta checks the callback URL with the verify token. */
function api_meta_verify(): void
{
    $mode = (string) ($_GET['hub_mode'] ?? '');
    $sent = (string) ($_GET['hub_verify_token'] ?? '');
    if ($mode === 'subscribe' && $sent !== '' && hash_equals(meta_verify_token(), $sent)) {
        header('Content-Type: text/plain');
        echo (string) ($_GET['hub_challenge'] ?? '');
        exit;
    }
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

/** POST /api/meta-leads – a new lead (signed with the app secret). */
function api_meta_leads(): void
{
    $raw = (string) file_get_contents('php://input');
    $secret = bk_get('meta_app_secret');
    $sig = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
    if ($secret === '' || !hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $sig)) {
        bk_set('meta_last_error', date('Y-m-d H:i') . ' – a webhook call was refused (signature did not match the app secret)');
        api_json(['ok' => false], 403);
    }
    bk_set('meta_last_hook', date('Y-m-d H:i:s'));
    $done = [];
    $j = json_decode($raw, true) ?: [];
    foreach ($j['entry'] ?? [] as $entry) {
        foreach ($entry['changes'] ?? [] as $ch) {
            $v = $ch['value'] ?? [];
            if (($ch['field'] ?? '') !== 'leadgen' || empty($v['leadgen_id'])) {
                continue;
            }
            try {
                $done[] = meta_process_lead((string) $v['leadgen_id'], null, $v)['outcome'];
            } catch (Throwable $ex) {
                error_log('Meta lead ' . $v['leadgen_id'] . ': ' . $ex->getMessage());
                bk_set('meta_last_error', date('Y-m-d H:i') . ' – ' . mb_substr($ex->getMessage(), 0, 200));
                $done[] = 'error';
            }
        }
    }
    // Always 200 once the signature is good, otherwise Meta keeps retrying. Failed leads show in Ops with a Retry button.
    api_json(['ok' => true, 'leads' => $done]);
}

/* ---------- Turning a lead into a family ---------- */

function meta_key(string $k): string
{
    return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($k)), '_');
}

/** Sort Meta's field_data into what Ops needs. Questions Ops doesn't recognise go in 'extra'. */
function meta_lead_fields(array $fieldData): array
{
    $o = ['parent' => '', 'first' => '', 'last' => '', 'email' => '', 'phone' => '', 'postcode' => '',
        'child' => '', 'child_dob' => '', 'child_age' => '', 'extra' => []];
    foreach ($fieldData as $f) {
        $raw = (string) ($f['name'] ?? '');
        $val = trim(implode(', ', array_map('strval', (array) ($f['values'] ?? []))));
        if ($val === '') {
            continue;
        }
        $k = meta_key($raw);
        $isChild = (bool) preg_match('/child|son|daughter|kid|player|boy|girl/', $k);
        if ($k === 'email' || (str_contains($k, 'email') && $o['email'] === '')) {
            $o['email'] = $val;
        } elseif ((str_contains($k, 'phone') || str_contains($k, 'mobile')) && $o['phone'] === '') {
            $o['phone'] = $val;
        } elseif ($k === 'full_name' && !$isChild) {
            $o['parent'] = $val;
        } elseif ($k === 'first_name') {
            $o['first'] = $val;
        } elseif ($k === 'last_name') {
            $o['last'] = $val;
        } elseif (preg_match('/post_?code|zip/', $k)) {
            $o['postcode'] = $val;
        } elseif (preg_match('/birth|dob/', $k) && $isChild) {
            $o['child_dob'] = $val;
        } elseif (preg_match('/birth|dob/', $k)) {
            // Meta's standard "Date of birth" question is the person filling in the form (the parent), not the child.
            $o['extra']["Parent's date of birth"] = $val;
        } elseif ($isChild && str_contains($k, 'name') && $o['child'] === '') {
            $o['child'] = $val;
        } elseif (preg_match('/(^|_)ages?($|_)|how_old/', $k) && $o['child_age'] === '') {
            $o['child_age'] = $val;
        } else {
            $o['extra'][ucfirst(str_replace('_', ' ', trim($raw, '_? ')))] = $val;
        }
    }
    if ($o['parent'] === '') {
        $o['parent'] = trim($o['first'] . ' ' . $o['last']);
    }
    return $o;
}

/** Meta date answers come as yyyy-mm-dd or mm/dd/yyyy (US); anything else goes through parse_dob. */
function meta_dob(string $s): ?string
{
    $s = trim($s);
    if (preg_match('/^\d{4}-\d{2}-\d{2}/', $s)) {
        return parse_dob(substr($s, 0, 10));
    }
    return parse_dob($s);
}

/**
 * Add one lead to Ops (safe to call twice: a lead already added is skipped).
 * $lead: the lead as fetched from Meta (null = fetch it). $hook: what the webhook said (kept in the log).
 */
function meta_process_lead(string $leadId, ?array $lead = null, array $hook = []): array
{
    $leadId = mb_substr($leadId, 0, 40);
    $row = Db::one('SELECT id, outcome FROM web_enquiries WHERE meta_lead_id = ?', [$leadId]);
    if ($row && !in_array($row['outcome'], ['received', 'error'], true)) {
        return ['outcome' => 'duplicate', 'id' => (int) $row['id']];
    }
    if (!$row) {
        try {
            $logId = Db::insert('web_enquiries', [
                'form_type' => META_FORM_TYPE,
                'meta_lead_id' => $leadId,
                'payload' => json_encode(['webhook' => $hook], JSON_UNESCAPED_UNICODE),
            ]);
        } catch (PDOException $ex) {
            if (($ex->errorInfo[1] ?? 0) === 1062) {
                return ['outcome' => 'duplicate'];
            }
            throw $ex;
        }
    } else {
        $logId = (int) $row['id'];
    }

    try {
        $lead ??= meta_api('GET', $leadId, ['fields' => 'created_time,field_data,ad_id,ad_name,adset_name,campaign_name,form_id,platform,is_organic']);
        $formName = '';
        if (!empty($lead['form_id'])) {
            $formName = meta_form_name((string) $lead['form_id']);
        }
        $d = meta_lead_fields($lead['field_data'] ?? []);
        $name = mb_substr($d['parent'], 0, 190);
        $email = strtolower(mb_substr($d['email'], 0, 190));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email = '';
        }
        $phone = clean_phone($d['phone']);
        $postcode = mb_substr(strtoupper($d['postcode']), 0, 20);
        Db::run('UPDATE web_enquiries SET lead_type = ?, parent_name = ?, parent_email = ?, payload = ? WHERE id = ?', [
            mb_substr($formName ?: (string) ($lead['ad_name'] ?? ''), 0, 60) ?: null, $name ?: null, $email ?: null,
            json_encode(['lead' => $lead, 'webhook' => $hook], JSON_UNESCAPED_UNICODE), $logId,
        ]);
        if ($name === '' && $email === '' && $phone === '') {
            Db::run("UPDATE web_enquiries SET outcome = 'ignored', error = 'no contact details' WHERE id = ?", [$logId]);
            return ['outcome' => 'ignored', 'id' => $logId];
        }

        $pdo = Db::pdo();
        $pdo->beginTransaction();
        $family = find_family($email, $phone);
        $created = false;
        if (!$family) {
            $familyId = Db::insert('families', [
                'kind' => 'parent',
                'name' => $name ?: ($email ?: $phone),
                'email' => $email ?: null,
                'phone' => $phone ?: null,
                'postcode' => $postcode ?: null,
                'membership_status' => 'New Enquiry',
            ]);
            $created = true;
        } else {
            $familyId = (int) $family['id'];
            $fill = [];
            if (!$family['phone'] && $phone) {
                $fill['phone'] = $phone;
            } elseif ($phone && clean_phone((string) $family['phone']) !== $phone && !$family['phone2']) {
                $fill['phone2'] = $phone;
            }
            if (!$family['email'] && $email) {
                $fill['email'] = $email;
            }
            if (!$family['postcode'] && $postcode) {
                $fill['postcode'] = $postcode;
            }
            if ($fill) {
                $sets = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($fill)));
                Db::run("UPDATE families SET $sets, updated_at = NOW() WHERE id = ?", [...array_values($fill), $familyId]);
            }
        }

        $childId = null;
        $parts = preg_split('/\s+/', trim($d['child'])) ?: [];
        $first = mb_substr((string) array_shift($parts), 0, 120);
        if ($first !== '') {
            $childId = Db::value('SELECT id FROM children WHERE family_id = ? AND LOWER(first_name) = LOWER(?) LIMIT 1', [$familyId, $first]);
            if (!$childId) {
                $childId = Db::insert('children', [
                    'family_id' => $familyId,
                    'first_name' => $first,
                    'last_name' => mb_substr(implode(' ', $parts), 0, 120) ?: null,
                    'date_of_birth' => $d['child_dob'] !== '' ? meta_dob($d['child_dob']) : null,
                    'status' => 'Pending Player',
                ]);
            }
        }

        $lines = ['Meta lead ad' . ($formName ? ' – form "' . $formName . '"' : '') . (!empty($lead['platform']) ? ' (' . ($lead['platform'] === 'ig' ? 'Instagram' : ($lead['platform'] === 'fb' ? 'Facebook' : $lead['platform'])) . ')' : '')];
        if (!empty($lead['campaign_name']) || !empty($lead['ad_name'])) {
            $lines[] = 'Ad: ' . trim(($lead['campaign_name'] ?? '') . ' › ' . ($lead['ad_name'] ?? ''), ' ›');
        }
        if ($d['child'] !== '' || $d['child_age'] !== '' || $d['child_dob'] !== '') {
            $lines[] = 'Child: ' . trim($d['child'] . ($d['child_age'] !== '' ? ', age ' . $d['child_age'] : '') . ($d['child_dob'] !== '' ? ', DOB ' . $d['child_dob'] : ''), ', ');
        }
        foreach ($d['extra'] as $q => $a) {
            $lines[] = $q . ': ' . $a;
        }
        $lines[] = $phone ? 'Phone: ' . $phone : '';
        $lines[] = $email ? 'Email: ' . $email : '';
        $lines[] = $postcode ? 'Postcode: ' . $postcode : '';
        // Out-of-area check (controllers/meta_area.php, 30 Nov 2026): flagged leads get the OUT OF AREA tag and the reason in the note.
        $away = function_exists('meta_area_check') ? meta_area_check($postcode, $d) : '';
        if ($away !== '') {
            array_splice($lines, 1, 0, ['OUT OF AREA: ' . $away]);
        }
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $familyId, 'body' => mb_substr(implode("\n", array_filter($lines)), 0, 5000), 'author_name' => 'Meta Ads']);
        tag_add('family', $familyId, 'META', 'meta');
        if ($away !== '') {
            tag_add('family', $familyId, 'OUT OF AREA', 'meta');
        }

        $who = $name ?: ($email ?: $phone);
        $kid = trim($d['child'] . ($d['child_age'] !== '' ? ' (' . $d['child_age'] . ')' : ''));
        // New Meta leads don't get a task: sales call every new lead anyway. A lead from an existing customer still does. 5 Nov 2026
        if (!$created) {
            Db::insert('tasks', [
                'title' => mb_substr(($created ? 'New Meta lead: ' : 'Meta lead (existing customer): ') . $who . ($kid !== '' ? ' – ' . $kid : ''), 0, 250),
                'board' => WEB_ENQUIRY_BOARD,
                'due_on' => date('Y-m-d'),
                'related_type' => 'family',
                'related_id' => $familyId,
            ]);
        }
        $outcome = $created ? 'new_family' : 'existing_family';
        Db::run('UPDATE web_enquiries SET outcome = ?, family_id = ?, child_id = ?, error = NULL WHERE id = ?', [$outcome, $familyId, $childId ?: null, $logId]);
        $pdo->commit();
        // Email the team so they can see leads are coming through (Admin → Online booking "notify" address, or setting meta_notify).
        try {
            $to = bk_get('meta_notify', bk_get('booking_notify', 'inbox@catalansoccer.com'));
            if ($to !== '') {
                $cs = Db::value('SELECT legacy_id FROM families WHERE id = ?', [$familyId]);
                bk_mail($to, ($created ? 'New Meta lead: ' : 'Meta lead (existing customer): ') . $who . ($kid !== '' ? ' – ' . $kid : '') . ($away !== '' ? ' (OUT OF AREA)' : ''),
                    ($created ? "A new lead has come in from Meta Ads and has been added to Ops.\n\n" : "A lead has come in from Meta Ads for an existing customer.\n\n")
                    . 'Name: ' . ($name ?: '—') . "\n" . implode("\n", array_filter($lines))
                    . "\n\nCS number: " . ($cs ? 'CS' . $cs : 'none yet')
                    . "\nOpen in Ops: https://ops.catalansoccer.com/families/" . $familyId);
            }
        } catch (Throwable $mailEx) {
            error_log('meta lead email: ' . $mailEx->getMessage());
        }
        return ['outcome' => $outcome, 'id' => $logId, 'family_id' => $familyId];
    } catch (Throwable $ex) {
        if (Db::pdo()->inTransaction()) {
            Db::pdo()->rollBack();
        }
        Db::run("UPDATE web_enquiries SET outcome = 'error', error = ? WHERE id = ?", [mb_substr($ex->getMessage(), 0, 255), $logId]);
        throw $ex;
    }
}

function meta_form_name(string $formId): string
{
    static $cache = [];
    if (!isset($cache[$formId])) {
        try {
            $cache[$formId] = (string) (meta_api('GET', $formId, ['fields' => 'name'])['name'] ?? '');
        } catch (Throwable) {
            $cache[$formId] = '';
        }
    }
    return $cache[$formId];
}

/** Pull leads from the last $days days from every form on the Page (catches anything the webhook missed). */
function meta_fetch_recent(int $days): array
{
    $pageId = bk_get('meta_page_id');
    $since = time() - $days * 86400;
    $n = ['new_family' => 0, 'existing_family' => 0, 'duplicate' => 0, 'ignored' => 0, 'error' => 0];
    $fields = 'created_time,field_data,ad_id,ad_name,adset_name,campaign_name,form_id,platform,is_organic';
    $forms = meta_api('GET', $pageId . '/leadgen_forms', ['fields' => 'id,name', 'limit' => 100]);
    foreach ($forms['data'] ?? [] as $form) {
        $page = meta_api('GET', $form['id'] . '/leads', [
            'fields' => $fields, 'limit' => 100,
            'filtering' => json_encode([['field' => 'time_created', 'operator' => 'GREATER_THAN', 'value' => $since]]),
        ]);
        for ($guard = 0; $guard < 20; $guard++) {
            foreach ($page['data'] ?? [] as $lead) {
                try {
                    $r = meta_process_lead((string) $lead['id'], $lead + ['form_id' => $form['id']], ['via' => 'fetch']);
                    $n[$r['outcome']] = ($n[$r['outcome']] ?? 0) + 1;
                } catch (Throwable) {
                    $n['error']++;
                }
            }
            if (empty($page['paging']['next'])) {
                break;
            }
            $page = meta_api('GET', (string) $page['paging']['next']);
        }
    }
    return $n;
}

/* ---------- Admin ---------- */

/** GET /admin/meta */
function admin_meta(): void
{
    Auth::requireAdmin();
    $rows = Db::all("SELECT w.*, f.name AS family FROM web_enquiries w LEFT JOIN families f ON f.id = w.family_id
        WHERE w.form_type = ? ORDER BY w.id DESC LIMIT 100", [META_FORM_TYPE]);
    render('admin/meta', [
        'title' => 'Meta leads',
        'rows' => $rows,
        'callback' => meta_callback_url(),
        'verify' => meta_verify_token(),
        'appId' => bk_get('meta_app_id'),
        'hasSecret' => bk_get('meta_app_secret') !== '',
        'hasUserToken' => bk_get('meta_user_token') !== '',
        'pageId' => bk_get('meta_page_id'),
        'pageName' => bk_get('meta_page_name'),
        'connected' => bk_get('meta_page_token') !== '' && bk_get('meta_connected_at') !== '',
        'connectedAt' => bk_get('meta_connected_at'),
        'lastHook' => bk_get('meta_last_hook'),
        'lastError' => bk_get('meta_last_error'),
    ]);
}

/** POST /admin/meta */
function admin_meta_save(): void
{
    Auth::requireAdmin();
    $a = (string) input('action', '');
    try {
        if ($a === 'settings') {
            foreach (['meta_app_id' => 'app_id', 'meta_page_id' => 'page_id'] as $k => $f) {
                bk_set($k, preg_replace('/\D+/', '', (string) input($f, '')));
            }
            foreach ([['meta_app_secret', 'app_secret'], ['meta_user_token', 'user_token']] as [$k, $f]) {
                $v = preg_replace('/\s+/', '', (string) input($f, ''));
                if ($v !== '') {
                    bk_set($k, $v);
                }
            }
            audit('meta_settings_saved');
            flash('Meta settings saved. Now press Connect.');
        } elseif ($a === 'connect') {
            meta_connect();
        } elseif ($a === 'fetch') {
            $days = max(1, min(90, (int) input('days', 7)));
            $n = meta_fetch_recent($days);
            audit('meta_fetch', null, null, $n + ['days' => $days]);
            flash("Checked the last $days days: {$n['new_family']} new families, {$n['existing_family']} existing customers, {$n['duplicate']} already in Ops"
                . ($n['ignored'] ? ", {$n['ignored']} with no contact details" : '') . ($n['error'] ? ", {$n['error']} failed" : '') . '.', $n['error'] ? 'bad' : 'good');
        } elseif ($a === 'retry') {
            $ok = 0;
            $bad = 0;
            foreach (Db::all("SELECT meta_lead_id FROM web_enquiries WHERE form_type = ? AND outcome IN ('received','error') AND meta_lead_id IS NOT NULL", [META_FORM_TYPE]) as $r) {
                try {
                    meta_process_lead((string) $r['meta_lead_id']);
                    $ok++;
                } catch (Throwable) {
                    $bad++;
                }
            }
            flash("$ok lead(s) added" . ($bad ? ", $bad still failing" : '') . '.', $bad ? 'bad' : 'good');
        } elseif ($a === 'area') {
            if (function_exists('meta_area_save')) {
                meta_area_save();
            }
        } elseif ($a === 'clear_error') {
            bk_set('meta_last_error', '');
        } elseif ($a === 'disconnect') {
            foreach (['meta_page_token', 'meta_user_token', 'meta_app_secret', 'meta_connected_at'] as $k) {
                bk_set($k, '');
            }
            audit('meta_disconnected');
            flash('Meta disconnected and the saved secret and token removed.');
        }
    } catch (Throwable $ex) {
        flash($ex->getMessage(), 'bad');
    }
    redirect('/admin/meta');
}

/** Get the Page token, subscribe the app to leadgen webhooks and the Page to the app. */
function meta_connect(): void
{
    $appId = bk_get('meta_app_id');
    $secret = bk_get('meta_app_secret');
    $user = bk_get('meta_user_token');
    if ($appId === '' || $secret === '' || $user === '') {
        throw new RuntimeException('Fill in the App ID, App secret and access token first.');
    }
    // 1. Which Page, and its token (from the system user token).
    $pages = meta_api('GET', 'me/accounts', ['fields' => 'id,name,access_token', 'limit' => 100], $user)['data'] ?? [];
    $pageId = bk_get('meta_page_id');
    $page = null;
    foreach ($pages as $p) {
        if ($pageId === '' ? count($pages) === 1 : $p['id'] === $pageId) {
            $page = $p;
        }
    }
    if (!$page) {
        $list = implode('; ', array_map(fn($p) => $p['name'] . ' = ' . $p['id'], $pages));
        throw new RuntimeException($pages
            ? 'Pick the Page: put its ID in "Facebook Page ID" and Connect again. Pages this token can see: ' . $list
            : 'This token can\'t see any Facebook Pages. In Business settings, give the system user the Page (Full control) and generate the token again.');
    }
    bk_set('meta_page_id', $page['id']);
    bk_set('meta_page_name', $page['name']);
    bk_set('meta_page_token', $page['access_token']);
    // 2. The app's webhook (Meta calls our GET straight away to check the verify token).
    meta_api('POST', $appId . '/subscriptions', [
        'object' => 'page',
        'callback_url' => meta_callback_url(),
        'verify_token' => meta_verify_token(),
        'fields' => 'leadgen',
        'include_values' => 'true',
    ], $appId . '|' . $secret);
    // 3. The Page sends its leads to the app.
    meta_api('POST', $page['id'] . '/subscribed_apps', ['subscribed_fields' => 'leadgen'], $page['access_token']);
    // 4. Check we can read the lead forms.
    $forms = meta_api('GET', $page['id'] . '/leadgen_forms', ['fields' => 'id,name', 'limit' => 100])['data'] ?? [];
    bk_set('meta_connected_at', date('Y-m-d H:i'));
    bk_set('meta_last_error', '');
    audit('meta_connected', null, null, ['page' => $page['id'], 'forms' => count($forms)]);
    flash('Connected to ' . $page['name'] . '. ' . count($forms) . ' lead form(s) found. New leads will now arrive in Ops within seconds.');
}
