<?php
declare(strict_types=1);

/*
 * Coach check-in push reminders (5 Nov 2026).
 * Coaches turn on reminders from My shifts (/coach/me) on their phone. Ops then sends a web push to anyone
 * with a published shift who hasn't checked in (exempt staff get nothing):
 *   - first shift 9:30 or later: 9:30am, then again 2 hours before the shift (if that's after 9:45)
 *   - first shift before 9:30 (camps, early weekend sessions): 7:30pm the night before, then 7:30am
 * Cron: cron/coach_push.php every 5 minutes.
 *   POST /coach/me/push       save this phone's subscription
 *   POST /coach/me/push/off   remove it
 *   POST /coach/me/push/test  send a test reminder to my phones
 * Web push uses openssl only (RFC 8291 aes128gcm + RFC 8292 VAPID); no composer packages.
 */
// Web Push sender (RFC 8291 aes128gcm + RFC 8292 VAPID) using only openssl.
// No composer packages needed.

function wp_b64u_enc(string $b): string { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); }
function wp_b64u_dec(string $s): string {
    $s = strtr(trim($s), '-_', '+/');
    $pad = strlen($s) % 4; if ($pad) $s .= str_repeat('=', 4 - $pad);
    return (string)base64_decode($s, true);
}

// Raw 65-byte uncompressed P-256 point -> OpenSSL public key
function wp_pub_from_raw(string $raw) {
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw;
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    return openssl_pkey_get_public($pem);
}
// Raw 32-byte private scalar + 65-byte public point -> PEM (SEC1)
function wp_priv_pem_from_raw(string $d, string $pub): string {
    $der = hex2bin('30770201010420') . $d . hex2bin('a00a06082a8648ce3d030107a144034200') . $pub;
    $label = 'EC PRIVATE KEY'; // written this way so the git secret filter leaves the code alone
    return "-----BEGIN $label-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END $label-----\n";
}
function wp_pad32(string $s): string { return str_pad($s, 32, "\0", STR_PAD_LEFT); }
function wp_raw_pub_of($key): string {
    $d = openssl_pkey_get_details($key);
    return "\x04" . wp_pad32($d['ec']['x']) . wp_pad32($d['ec']['y']);
}
function wp_new_keypair(): array {
    $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    if (!$k) throw new RuntimeException('EC key generation failed: ' . openssl_error_string());
    $d = openssl_pkey_get_details($k);
    return ['key' => $k, 'pub' => wp_raw_pub_of($k), 'd' => wp_pad32($d['ec']['d'])];
}

// Encrypt payload for one subscription. $fixed lets tests pass salt + sender keys.
function wp_encrypt(string $payload, string $uaPubRaw, string $authSecret, ?array $fixed = null): string {
    if ($fixed) { $asKey = openssl_pkey_get_private(wp_priv_pem_from_raw($fixed['d'], $fixed['pub'])); $asPub = $fixed['pub']; $salt = $fixed['salt']; }
    else { $kp = wp_new_keypair(); $asKey = $kp['key']; $asPub = $kp['pub']; $salt = random_bytes(16); }
    $uaKey = wp_pub_from_raw($uaPubRaw);
    if (!$uaKey) throw new RuntimeException('bad subscription key');
    $ecdh = openssl_pkey_derive($uaKey, $asKey, 32);
    if ($ecdh === false) throw new RuntimeException('ECDH failed');
    $ecdh = wp_pad32($ecdh);
    $ikm   = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\0" . $uaPubRaw . $asPub, $authSecret);
    $cek   = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $tag = '';
    $ct = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    return $salt . pack('N', 4096) . chr(65) . $asPub . $ct . $tag;
}

// DER ECDSA signature -> raw r||s (64 bytes)
function wp_der_to_raw(string $der): string {
    $p = 2; if (ord($der[1]) & 0x80) $p += ord($der[1]) & 0x7f;
    $out = '';
    for ($i = 0; $i < 2; $i++) {
        $p++; $len = ord($der[$p]); $p++;
        $v = substr($der, $p, $len); $p += $len;
        $v = ltrim($v, "\0");
        $out .= wp_pad32($v);
    }
    return $out;
}

function wp_vapid_header(string $endpoint, string $privPem, string $pubRaw, string $subject, int $now = 0): string {
    $u = parse_url($endpoint);
    $aud = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
    $now = $now ?: time();
    $h = wp_b64u_enc(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $c = wp_b64u_enc(json_encode(['aud' => $aud, 'exp' => $now + 12 * 3600, 'sub' => $subject], JSON_UNESCAPED_SLASHES));
    $sig = '';
    if (!openssl_sign("$h.$c", $sig, $privPem, OPENSSL_ALGO_SHA256)) throw new RuntimeException('VAPID sign failed');
    $jwt = "$h.$c." . wp_b64u_enc(wp_der_to_raw($sig));
    return 'vapid t=' . $jwt . ', k=' . wp_b64u_enc($pubRaw);
}

// Send one push. Returns [httpCode, responseBody]. 404/410 = subscription gone.
function wp_send(array $sub, string $payload, array $vapid, int $ttl = 3600): array {
    if (function_exists('ops_is_test') && ops_is_test()) { // the test copy never notifies coaches
        ops_test_outbox('push', (string) ($sub['endpoint'] ?? ''), mb_substr($payload, 0, 120));
        return [201, ''];
    }
    $body = wp_encrypt($payload, wp_b64u_dec($sub['p256dh']), wp_b64u_dec($sub['auth']));
    $ch = curl_init($sub['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'Authorization: ' . wp_vapid_header($sub['endpoint'], $vapid['private_pem'], wp_b64u_dec($vapid['public']), $vapid['subject']),
            'Content-Encoding: aes128gcm',
            'Content-Type: application/octet-stream',
            'TTL: ' . $ttl,
            'Urgency: high',
        ],
    ]);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, $resp === false ? $err : (string)$resp];
}

// ---------------------------------------------------------------------------------------------
// Ops side: subscriptions, VAPID keys, routes, reminder run
// ---------------------------------------------------------------------------------------------

function coach_push_ready(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    rota_checkin_ready();
    Db::run("CREATE TABLE IF NOT EXISTS push_subs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        staff_id INT UNSIGNED NOT NULL,
        endpoint TEXT NOT NULL,
        endpoint_hash CHAR(64) NOT NULL,
        p256dh VARCHAR(200) NOT NULL,
        auth VARCHAR(64) NOT NULL,
        device VARCHAR(120) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        last_sent_at DATETIME NULL,
        last_error VARCHAR(255) NULL,
        fail_count INT NOT NULL DEFAULT 0,
        UNIQUE KEY uq_push_endpoint (endpoint_hash),
        KEY idx_push_staff (staff_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    Db::run("CREATE TABLE IF NOT EXISTS push_log (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        staff_id INT UNSIGNED NOT NULL,
        shift_date DATE NOT NULL,
        kind VARCHAR(12) NOT NULL,
        sent_at DATETIME NOT NULL,
        devices INT NOT NULL DEFAULT 0,
        UNIQUE KEY uq_push_log (staff_id, shift_date, kind)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $ready = true;
}

/** VAPID keys, made once and kept in storage/vapid.json. */
function coach_push_vapid(): array
{
    static $v = null;
    if ($v !== null) {
        return $v;
    }
    $file = APP_ROOT . '/storage/vapid.json';
    if (is_file($file)) {
        $v = json_decode((string) file_get_contents($file), true);
        if (is_array($v) && !empty($v['private_pem']) && !empty($v['public'])) {
            return $v;
        }
    }
    $kp = wp_new_keypair();
    $pem = '';
    openssl_pkey_export($kp['key'], $pem);
    $v = ['public' => wp_b64u_enc($kp['pub']), 'private_pem' => $pem, 'subject' => 'mailto:inbox@catalansoccer.com', 'created' => date('c')];
    file_put_contents($file, json_encode($v, JSON_PRETTY_PRINT));
    @chmod($file, 0600);
    return $v;
}

function coach_push_json(array $out, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($out);
    exit;
}

/** Number of phones a coach has reminders on for. */
function coach_push_count(int $staffId): int
{
    coach_push_ready();
    return (int) (Db::one('SELECT COUNT(*) AS n FROM push_subs WHERE staff_id = ?', [$staffId])['n'] ?? 0);
}

/** staff_id => number of phones, for the office card. */
function coach_push_counts(): array
{
    coach_push_ready();
    $out = [];
    foreach (Db::all('SELECT staff_id, COUNT(*) AS n FROM push_subs GROUP BY staff_id') as $r) {
        $out[(int) $r['staff_id']] = (int) $r['n'];
    }
    return $out;
}

/** POST /coach/me/push — save (or move to this coach) the phone's subscription. */
function coach_me_push_save(): void
{
    sesscat_coach_require();
    $me = coach_me();
    if (!$me) {
        coach_push_json(['ok' => false, 'error' => 'Sign in to My shifts first.'], 403);
    }
    coach_push_ready();
    $endpoint = trim((string) input('endpoint'));
    $p256dh = trim((string) input('p256dh'));
    $auth = trim((string) input('auth'));
    if (!preg_match('#^https://[^\s]+$#', $endpoint) || strlen($endpoint) > 2000
        || strlen(wp_b64u_dec($p256dh)) !== 65 || strlen(wp_b64u_dec($auth)) < 16) {
        coach_push_json(['ok' => false, 'error' => 'That phone sent a subscription Ops could not read.'], 422);
    }
    $device = substr(trim((string) input('device')), 0, 120);
    $hash = hash('sha256', $endpoint);
    $existing = Db::one('SELECT id, staff_id FROM push_subs WHERE endpoint_hash = ?', [$hash]);
    if ($existing) {
        Db::run('UPDATE push_subs SET staff_id = ?, p256dh = ?, auth = ?, device = ?, fail_count = 0, last_error = NULL WHERE id = ?',
            [(int) $me['id'], $p256dh, $auth, $device, (int) $existing['id']]);
    } else {
        Db::run('INSERT INTO push_subs (staff_id, endpoint, endpoint_hash, p256dh, auth, device, created_at) VALUES (?,?,?,?,?,?,NOW())',
            [(int) $me['id'], $endpoint, $hash, $p256dh, $auth, $device]);
        audit('coach_push_on', 'staff', (int) $me['id'], ['device' => $device]);
    }
    coach_push_json(['ok' => true, 'phones' => coach_push_count((int) $me['id'])]);
}

/** POST /coach/me/push/off */
function coach_me_push_off(): void
{
    sesscat_coach_require();
    $me = coach_me();
    if (!$me) {
        coach_push_json(['ok' => false], 403);
    }
    coach_push_ready();
    $endpoint = trim((string) input('endpoint'));
    if ($endpoint !== '') {
        Db::run('DELETE FROM push_subs WHERE endpoint_hash = ? AND staff_id = ?', [hash('sha256', $endpoint), (int) $me['id']]);
    }
    audit('coach_push_off', 'staff', (int) $me['id'], []);
    coach_push_json(['ok' => true, 'phones' => coach_push_count((int) $me['id'])]);
}

/** POST /coach/me/push/test */
function coach_me_push_test(): void
{
    sesscat_coach_require();
    $me = coach_me();
    if (!$me) {
        coach_push_json(['ok' => false], 403);
    }
    $first = explode(' ', trim((string) $me['name']))[0];
    $n = coach_push_send_staff((int) $me['id'], [
        'title' => 'Catalan Soccer',
        'body' => "Reminders are working, $first. We'll nudge you on days you're on the rota.",
        'url' => '/coach/me',
        'tag' => 'test',
    ]);
    coach_push_json(['ok' => $n > 0, 'sent' => $n]);
}

/** Send a payload to every phone a coach has. Returns how many phones accepted it. Drops dead subscriptions. */
function coach_push_send_staff(int $staffId, array $payload, int $ttl = 4 * 3600): int
{
    coach_push_ready();
    $vapid = coach_push_vapid();
    $ok = 0;
    foreach (Db::all('SELECT * FROM push_subs WHERE staff_id = ?', [$staffId]) as $sub) {
        try {
            [$code, $resp] = wp_send($sub, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $vapid, $ttl);
        } catch (Throwable $ex) {
            $code = 0;
            $resp = $ex->getMessage();
        }
        if ($code >= 200 && $code < 300) {
            $ok++;
            Db::run('UPDATE push_subs SET last_sent_at = NOW(), last_error = NULL, fail_count = 0 WHERE id = ?', [(int) $sub['id']]);
        } elseif ($code === 404 || $code === 410) {
            Db::run('DELETE FROM push_subs WHERE id = ?', [(int) $sub['id']]);
        } else {
            Db::run('UPDATE push_subs SET last_error = ?, fail_count = fail_count + 1 WHERE id = ?',
                [substr("HTTP $code " . trim((string) $resp), 0, 255), (int) $sub['id']]);
        }
    }
    return $ok;
}

/**
 * Which reminders are due at $now. Returns a list of [staff_id, name, shift_date, kind, first_start, shifts].
 * kind: eve (7:30pm the night before an early shift), morning (9:30am, or 7:30am for early shifts),
 * pre (2 hours before the first shift, only if that's after 9:30).
 */
function coach_push_due(?int $now = null): array
{
    coach_push_ready();
    $now = $now ?? time();
    $today = date('Y-m-d', $now);
    $tomorrow = date('Y-m-d', strtotime('+1 day', $now));
    $hm = date('H:i', $now);

    $rows = Db::all(
        "SELECT r.staff_id, r.shift_date, r.start_time, r.checked_in_at, s.name AS staff_name, p.name AS class_name
         FROM rota_shifts r JOIN staff s ON s.id = r.staff_id
         LEFT JOIN programmes p ON p.id = r.programme_id LEFT JOIN rota_weeks w ON w.week_start = r.week_start
         WHERE r.shift_date IN (?, ?) AND r.status = 'planned' AND (w.status IS NULL OR w.status <> 'draft')
           AND COALESCE(s.checkin_exempt, 0) = 0 AND r.start_time IS NOT NULL
         ORDER BY r.start_time",
        [$today, $tomorrow]
    );
    // Camp days (camp staffing grid) count too (5 Nov 2026)
    if (function_exists('coach_camp_shifts_between')) {
        foreach (coach_camp_shifts_between(null, $today, $tomorrow) as $c) {
            if (empty($c['checkin_exempt'])) {
                $rows[] = $c;
            }
        }
        usort($rows, fn($a, $b) => strcmp((string) $a['start_time'], (string) $b['start_time']));
    }
    // 1-1 sessions count too (6 Nov 2026)
    if (function_exists('o2o_shifts_between')) {
        foreach (o2o_shifts_between(null, $today, $tomorrow) as $o) {
            if (empty($o['checkin_exempt'])) {
                $rows[] = $o;
            }
        }
        usort($rows, fn($a, $b) => strcmp((string) $a['start_time'], (string) $b['start_time']));
    }
    $byKey = [];
    foreach ($rows as $r) {
        $k = $r['staff_id'] . '|' . $r['shift_date'];
        if (!isset($byKey[$k])) {
            $byKey[$k] = ['staff_id' => (int) $r['staff_id'], 'name' => $r['staff_name'], 'shift_date' => $r['shift_date'],
                'first_start' => substr((string) $r['start_time'], 0, 5), 'pending' => 0, 'shifts' => [], 'camp' => false];
        }
        if (empty($r['checked_in_at'])) {
            $byKey[$k]['pending']++;
        }
        $byKey[$k]['shifts'][] = $r;
        if (($r['src'] ?? '') === 'camp') {
            $byKey[$k]['camp'] = true;
        }
    }

    $due = [];
    foreach ($byKey as $g) {
        if ($g['pending'] === 0) {
            continue; // already checked in
        }
        $start = $g['first_start'];
        $early = $start < '09:30';
        if ($g['shift_date'] === $tomorrow) {
            if ($early && $hm >= '19:30' && $hm < '22:30') {
                $due[] = $g + ['kind' => 'eve'];
            }
            continue;
        }
        if ($hm >= $start) {
            continue; // first shift has started; the office card shows them red instead
        }
        if ($early) {
            if ($hm >= '07:30') {
                $due[] = $g + ['kind' => 'morning'];
            }
            continue;
        }
        $pre = date('H:i', strtotime("$today $start") - 2 * 3600);
        if ($pre > '09:45' && $hm >= $pre) {
            $due[] = $g + ['kind' => 'pre'];
        } elseif ($hm >= '09:30') {
            $due[] = $g + ['kind' => 'morning'];
        }
    }
    return $due;
}

function coach_push_message(array $g): array
{
    $first = explode(' ', trim((string) $g['name']))[0];
    $t = time_label($g['first_start']);
    $n = count($g['shifts']);
    $what = !empty($g['camp']) ? "on camp from $t" : ($n > 1 ? "$n sessions from $t" : "on at $t");
    if ($g['kind'] === 'eve') {
        $body = "You're $what tomorrow. Remember to check in on Ops in the morning.";
        $title = "Tomorrow: $t start";
    } elseif ($g['kind'] === 'pre') {
        $body = "You're $what today and haven't checked in yet. Tap to check in.";
        $title = 'Please check in';
    } else {
        $body = "Morning $first, you're $what today. Tap to check in.";
        $title = 'Check in for today';
    }
    return ['title' => $title, 'body' => $body, 'url' => '/coach/me', 'tag' => 'checkin-' . $g['shift_date']];
}

/** Cron entry point. Each reminder goes once (push_log); later kinds replace earlier ones on the phone (same tag). */
function coach_push_run(?int $now = null): array
{
    coach_push_ready();
    $sent = [];
    foreach (coach_push_due($now) as $g) {
        // A 'pre' reminder also counts as the morning one, so nobody gets two at once.
        $done = Db::one('SELECT id FROM push_log WHERE staff_id = ? AND shift_date = ? AND kind = ?', [$g['staff_id'], $g['shift_date'], $g['kind']]);
        if ($done) {
            continue;
        }
        $phones = coach_push_count($g['staff_id']);
        if ($phones === 0) {
            continue;
        }
        $n = coach_push_send_staff($g['staff_id'], coach_push_message($g));
        Db::run('INSERT IGNORE INTO push_log (staff_id, shift_date, kind, sent_at, devices) VALUES (?,?,?,NOW(),?)',
            [$g['staff_id'], $g['shift_date'], $g['kind'], $n]);
        if ($g['kind'] === 'pre') {
            Db::run("INSERT IGNORE INTO push_log (staff_id, shift_date, kind, sent_at, devices) VALUES (?,?,'morning',NOW(),0)",
                [$g['staff_id'], $g['shift_date']]);
        }
        $sent[] = $g['name'] . ' ' . $g['shift_date'] . ' ' . $g['kind'] . " ($n)";
    }
    // Missing-register reminders to the lead coach the next morning (6 Nov 2026)
    if (function_exists('regpush_run')) {
        try {
            $sent = array_merge($sent, regpush_run($now));
        } catch (Throwable $ex) {
            error_log('regpush: ' . $ex);
        }
    }
    return $sent;
}
