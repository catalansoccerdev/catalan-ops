<?php
declare(strict_types=1);

/*
 * Birthday present email (23 Dec 2026, Matt).
 *
 * "An email to go to customers whose child has a birthday coming up with a mega card and kit promo. To give us
 * time to order the mega cards or kit, it would probably want to go six weeks to four weeks before the birthday
 * and have a cut off date of three weeks before to guarantee."
 *   - Not a discount: a well-timed present idea ("if your kid loves football…").
 *   - Who: children with a class place now (live or next term), and children who left a class in the last 6 months
 *     (not failed trials or joined by mistake). Families who press "stop" in an email never get another.
 *   - Sent automatically every morning from 9am (autopilot cron), once per child per birthday, when the birthday is
 *     between 6 and 4 weeks away; "order by" is 3 weeks before. One email per family per day: a sibling's comes
 *     the next morning (twins share one). Switch and wording on Ops → Admin → Birthday email; off until switched on.
 *   - The button signs the parent straight into the Shop tab of their account (the link works for 3 days).
 * Tables bday_sent, bday_optout (created on first use).
 */

const BDAY_SUBJECT = 'Birthday present ideas for {child}';
const BDAY_TEXT = <<<'TXT'
Hi {parent},

{child} turns {age} on {birthday}. If you're stuck for present ideas, here are two things football-mad Catalan players love.

A Mega Card of a football hero
A giant collector card of one of their football heroes, printed for them and {mega_handover}. {mega_price} each.
{megacards}

Catalan kit
Real Catalan kit in their size, {kit_handover}.
{kit}

To be sure it's ready for {child}'s birthday, order by {order_by}.

{button}

Happy early birthday to {child} from everyone at Catalan!
TXT;
const BDAY_HANDOVER = [
    'member_mega' => 'handed out by their coach at class', 'member_kit' => 'ready to collect at class',
    'leaver_mega' => 'ready to collect at a Catalan class at Goals Leeds, Redcote Lane', 'leaver_kit' => 'ready to collect at a Catalan class at Goals Leeds, Redcote Lane',
];

function bday_tables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    Db::run("CREATE TABLE IF NOT EXISTS bday_sent (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        child_id INT UNSIGNED NOT NULL,
        family_id INT UNSIGNED NOT NULL,
        birthday DATE NOT NULL,
        kind VARCHAR(8) NOT NULL DEFAULT 'member',
        to_addr VARCHAR(190) NULL,
        ok TINYINT(1) NOT NULL DEFAULT 0,
        error VARCHAR(190) NULL,
        test TINYINT(1) NOT NULL DEFAULT 0,
        sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_child_bday (child_id, birthday, test), KEY k_family (family_id, sent_at), KEY k_sent (sent_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    Db::run("CREATE TABLE IF NOT EXISTS bday_optout (
        family_id INT UNSIGNED PRIMARY KEY,
        how VARCHAR(10) NOT NULL DEFAULT 'link',
        user_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Settings, with the defaults Matt asked for. */
function bday_cfg(): array
{
    $n = fn (string $k, int $d) => max(0, (int) (bk_get($k, (string) $d) ?: $d));
    $from = $n('bday_from_days', 42);
    $to = min($from, $n('bday_to_days', 28));
    $cut = min($to, $n('bday_cutoff_days', 21));
    return [
        'on' => bk_get('bday_on', '0') === '1', 'from' => $from, 'to' => $to, 'cutoff' => $cut,
        'subject' => bk_get('bday_subject', '') ?: BDAY_SUBJECT, 'text' => bk_get('bday_text', '') ?: BDAY_TEXT,
        'member_mega' => bk_get('bday_member_mega', '') ?: BDAY_HANDOVER['member_mega'], 'member_kit' => bk_get('bday_member_kit', '') ?: BDAY_HANDOVER['member_kit'],
        'leaver_mega' => bk_get('bday_leaver_mega', '') ?: BDAY_HANDOVER['leaver_mega'], 'leaver_kit' => bk_get('bday_leaver_kit', '') ?: BDAY_HANDOVER['leaver_kit'],
        'max' => $n('bday_max_per_day', 150),
    ];
}

/** The next birthday on or after $today, and the age they turn. Feb 29 birthdays are on Feb 28 in other years. */
function bday_next(string $dob, string $today): ?array
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $dob, $m) || (int) $m[1] < 1990) {
        return null;
    }
    $y = (int) substr($today, 0, 4);
    foreach ([$y, $y + 1] as $yy) {
        $md = $m[2] . '-' . $m[3];
        if ($md === '02-29' && !checkdate(2, 29, $yy)) {
            $md = '02-28';
        }
        $d = $yy . '-' . $md;
        if ($d >= $today) {
            return ['date' => $d, 'age' => $yy - (int) $m[1], 'days' => (int) round((strtotime($d) - strtotime($today)) / 86400)];
        }
    }
    return null;
}

/**
 * Children whose birthday is between $nearDays and $farDays away, with a parent email and not stopped, who either
 * have a class place running past their "order by" date (kind member: cards and kit handed over at class) or had a
 * class place in the last 6 months (kind leaver: collect from us). Trials, failed trials and joined-by-mistake
 * don't count. One row per child.
 */
function bday_candidates(string $today, int $nearDays, int $farDays, ?int $cutoff = null): array
{
    bday_tables();
    if (function_exists('lr_table')) {
        lr_table();
    }
    $cutoff = $cutoff ?? bday_cfg()['cutoff'];
    $rows = Db::all(
        "SELECT c.id AS child_id, c.first_name, c.date_of_birth, f.id AS family_id, f.name AS family, f.email, f.email2, f.legacy_id,
                MAX(CASE WHEN e.status = 'active' AND p.status IN ('live', 'pending') THEN COALESCE(p.ends_on, '2099-12-31') END) AS class_until,
                MAX(CASE WHEN e.status = 'left' THEN e.left_on WHEN p.status = 'complete' THEN p.ends_on END) AS last_class
         FROM children c JOIN families f ON f.id = c.family_id
         JOIN enrolments e ON e.child_id = c.id AND e.trial = 0
              AND COALESCE(e.left_reason, '') NOT REGEXP 'failed trial|by mistake'
              AND NOT EXISTS (SELECT 1 FROM leave_reasons lr WHERE lr.enrolment_id = e.id AND lr.cancelled_at IS NULL AND lr.reason_key IN ('trial', 'mistake'))
         JOIN programmes p ON p.id = e.programme_id AND p.type = 'class' AND p.archived = 0 AND p.name NOT LIKE 'Lapsed%' AND p.name NOT LIKE '%Paid Lapse%'
         WHERE c.date_of_birth IS NOT NULL AND c.date_of_birth > '1990-01-01'
           AND NOT EXISTS (SELECT 1 FROM bday_optout o WHERE o.family_id = f.id)
         GROUP BY c.id, c.first_name, c.date_of_birth, f.id, f.name, f.email, f.email2, f.legacy_id"
    );
    $since = date('Y-m-d', strtotime($today . ' -183 days'));
    $out = [];
    foreach ($rows as $r) {
        $b = bday_next((string) $r['date_of_birth'], $today);
        if (!$b || $b['days'] < $nearDays || $b['days'] > $farDays || $b['age'] < 3 || $b['age'] > 17) {
            continue;
        }
        $orderBy = date('Y-m-d', strtotime($b['date'] . " -$cutoff days"));
        $until = (string) ($r['class_until'] ?? '');
        $last = max((string) ($r['last_class'] ?? ''), $until !== '' ? min($until, $today) : '');
        if ($until !== '' && $until >= $orderBy) {
            $kind = 'member';
        } elseif ($last !== '' && $last >= $since) {
            $kind = 'leaver';
        } else {
            continue;
        }
        $email = function_exists('portal_family_email') ? portal_family_email($r) : strtolower(trim((string) $r['email']));
        if ($email === '') {
            continue;
        }
        $out[] = $r + ['birthday' => $b['date'], 'age' => $b['age'], 'days' => $b['days'], 'kind' => $kind, 'to' => $email, 'order_by' => $orderBy];
    }
    usort($out, fn ($a, $b) => [$a['days'], $a['family_id'], $a['first_name']] <=> [$b['days'], $b['family_id'], $b['first_name']]);
    return $out;
}

/** Who the next run sends to: in the window, not already sent this birthday, one family per day (twins together). */
function bday_due(string $today, ?array $cfg = null): array
{
    $cfg = $cfg ?? bday_cfg();
    $sent = [];
    foreach (Db::all('SELECT child_id, birthday FROM bday_sent WHERE test = 0 AND ok = 1 AND birthday >= ?', [$today]) as $s) {
        $sent[(int) $s['child_id'] . '|' . $s['birthday']] = true; // a failed send tries again tomorrow
    }
    $todayFams = [];
    foreach (Db::all('SELECT DISTINCT family_id FROM bday_sent WHERE test = 0 AND DATE(sent_at) = ?', [$today]) as $s) {
        $todayFams[(int) $s['family_id']] = true;
    }
    $groups = [];
    foreach (bday_candidates($today, $cfg['to'], $cfg['from'], $cfg['cutoff']) as $c) {
        if (isset($sent[$c['child_id'] . '|' . $c['birthday']]) || isset($todayFams[(int) $c['family_id']])) {
            continue;
        }
        $fid = (int) $c['family_id'];
        // The nearest birthday first, so it can't drop out of the window; a sibling's goes tomorrow (twins together)
        if (!isset($groups[$fid])) {
            $groups[$fid] = [$c];
        } elseif ($groups[$fid][0]['birthday'] === $c['birthday']) {
            $groups[$fid][] = $c;
        }
    }
    return array_values($groups);
}

/* ---------------------------------------------------------------- what's in the email */

/** Mega Cards: open or not, the price, and three designs (featured first) with picture links. */
function bday_megacards(): ?array
{
    try {
        $s = ['shop_open' => '1', 'deadline_date' => '', 'price_pence' => '2500'];
        foreach (Db::all("SELECT setting_key, setting_value FROM mega_card_settings WHERE setting_key IN ('shop_open', 'deadline_date', 'price_pence')") as $r) {
            $s[$r['setting_key']] = (string) $r['setting_value'];
        }
        if ($s['shop_open'] !== '1' || ($s['deadline_date'] !== '' && date('Y-m-d') > $s['deadline_date'])) {
            return null;
        }
        $cards = Db::all("SELECT name, image FROM mega_cards WHERE is_active = 1 AND image IS NOT NULL AND image <> '' AND name <> '' ORDER BY is_featured DESC, sort_order, id LIMIT 3");
    } catch (Throwable $e) {
        return null;
    }
    if (!$cards) {
        return null;
    }
    $pence = max(100, (int) $s['price_pence']);
    return ['price' => '£' . ($pence % 100 ? number_format($pence / 100, 2) : (string) ($pence / 100)),
        'cards' => array_map(fn ($c) => ['name' => (string) $c['name'], 'img' => PORTAL_SITE . '/megacards/cards/' . rawurlencode((string) $c['image'])], $cards)];
}

/** Up to three kit items on sale (shop order, or the ones picked on the settings page), with a photo and a price.
 *  Same rules as the portal Shop tab (ops_app/portal/shop.php pa_shop_kit): bundles priced from their parts,
 *  off if a part is off; single items off when sold out. */
function bday_kit(): array
{
    $dir = dirname(APP_ROOT) . '/public_html/shop';
    $json = @file_get_contents($dir . '/data/products.json');
    $data = $json ? json_decode($json, true) : null;
    $shop = [];
    foreach ((array) ($data['products'] ?? []) as $p) {
        if (!empty($p['slug'])) {
            $shop[(string) $p['slug']] = $p;
        }
    }
    if (!$shop) {
        return [];
    }
    try {
        $rows = Db::all('SELECT p.id, p.name, p.shop_slug, p.price, p.youth_price, p.active, p.is_bundle,
                                (SELECT COALESCE(SUM(s.quantity), 0) FROM product_stock s WHERE s.product_id = p.id) AS stock
                         FROM products p WHERE p.shop_slug IS NOT NULL ORDER BY p.sort_order, p.id');
    } catch (Throwable $e) {
        return [];
    }
    $bySlug = [];
    foreach ($rows as $r) {
        $bySlug[(string) $r['shop_slug']] = $r;
    }
    $pick = array_values(array_filter(array_map('trim', explode(',', bk_get('bday_kit_slugs', '')))));
    if ($pick) {
        $order = array_flip($pick);
        $rows = array_values(array_filter($rows, fn ($r) => isset($order[(string) $r['shop_slug']])));
        usort($rows, fn ($a, $b) => $order[(string) $a['shop_slug']] <=> $order[(string) $b['shop_slug']]);
    }
    $out = [];
    foreach ($rows as $r) {
        $slug = (string) $r['shop_slug'];
        if (!(int) $r['active'] || !isset($shop[$slug]) || (!$pick && preg_match('/christmas|stocking|xmas/i', (string) $r['name'] . ' ' . $slug))) {
            continue; // Christmas items only when picked on purpose
        }
        $p = $shop[$slug];
        $parts = (array) ($p['bundle'] ?? []);
        $prices = [];
        if ($parts) {
            $sum = 0.0;
            foreach ($parts as $part) {
                if (!isset($bySlug[$part]) || !(int) $bySlug[$part]['active']) {
                    continue 2;
                }
                $sum += (float) ($bySlug[$part]['price'] !== null ? $bySlug[$part]['price'] : $bySlug[$part]['youth_price']);
            }
            $prices = $r['price'] !== null ? [(float) $r['price']] : array_merge([$sum], $r['youth_price'] !== null ? [(float) $r['youth_price']] : []);
        } else {
            if ((int) $r['stock'] <= 0) {
                continue; // sold out: don't suggest it
            }
            foreach ([$r['price'], $r['youth_price']] as $v) {
                if ($v !== null) {
                    $prices[] = (float) $v;
                }
            }
        }
        $img = '';
        foreach ((array) ($p['images'] ?? []) as $file) {
            if (is_file($dir . '/images/' . $slug . '/' . $file)) {
                $img = PORTAL_SITE . '/shop/images/' . rawurlencode($slug) . '/' . rawurlencode((string) $file);
                break;
            }
        }
        if (!$prices || $img === '') {
            continue;
        }
        $out[] = ['slug' => $slug, 'name' => preg_replace('/^Catalan\s+/i', '', (string) $p['name']), 'img' => $img,
            'price' => (count(array_unique(array_map('strval', $prices))) > 1 ? 'From ' : '') . '£' . number_format(min($prices), 2)];
        if (count($out) >= 3) {
            break;
        }
    }
    return $out;
}

/** Every kit item with a shop page, for the "which kit to show" picker. */
function bday_kit_all(): array
{
    try {
        return Db::all('SELECT name, shop_slug, active FROM products WHERE shop_slug IS NOT NULL ORDER BY sort_order, id');
    } catch (Throwable $e) {
        return [];
    }
}

/** Signed "stop these emails" link for a family. */
function bday_stop_url(int $fid): string
{
    $key = bk_get('bday_link_secret', '');
    if ($key === '') {
        $key = bin2hex(random_bytes(24));
        bk_set('bday_link_secret', $key);
    }
    $base = isset($_SERVER['HTTP_HOST']) ? 'https://' . $_SERVER['HTTP_HOST'] : (ops_is_test() ? 'https://test.ops.catalansoccer.com' : 'https://ops.catalansoccer.com');
    return $base . '/birthday-emails/stop/' . $fid . '?s=' . substr(hash_hmac('sha256', 'bday-stop|' . $fid, $key), 0, 24);
}

function bday_stop_ok(int $fid, string $sig): bool
{
    $key = bk_get('bday_link_secret', '');
    return $key !== '' && hash_equals(substr(hash_hmac('sha256', 'bday-stop|' . $fid, $key), 0, 24), $sig);
}

/** Subject, plain text and HTML for one family group. $link = the button's address. */
function bday_compose(array $group, array $cfg, string $link, string $stop): array
{
    $c = $group[0];
    $names = array_map(fn ($x) => trim((string) $x['first_name']), $group);
    $child = count($names) > 1 ? implode(' and ', $names) : $names[0];
    $mega = bday_megacards();
    $kit = bday_kit();
    $kind = $c['kind'];
    $vars = [
        '{parent}' => (function_exists('portal_first_name') ? portal_first_name((string) $c['family']) : '') ?: 'there',
        '{child}' => $child, '{age}' => (string) $c['age'], '{birthday}' => date('l j F', strtotime($c['birthday'])),
        '{order_by}' => date('l j F', strtotime($c['birthday'] . ' -' . $cfg['cutoff'] . ' days')),
        '{mega_handover}' => $cfg[$kind . '_mega'], '{kit_handover}' => $cfg[$kind . '_kit'], '{mega_price}' => $mega['price'] ?? '£25',
    ];
    if (count($group) > 1) {
        $vars['{child} turns'] = $child . ' turn'; // twins: "Leo and Mia turn 8"
    }
    $subject = strtr($cfg['subject'], $vars);
    $tpl = strtr($cfg['text'], $vars);
    // Plain text
    $megaText = $mega ? 'Designs include ' . implode(', ', array_column($mega['cards'], 'name')) . '.' : '';
    $kitText = $kit ? implode("\n", array_map(fn ($k) => '- ' . $k['name'] . ' (' . $k['price'] . ')', $kit)) : '';
    $text = strtr($tpl, ['{megacards}' => $megaText, '{kit}' => $kitText, '{button}' => "Choose a present: $link\n(The link signs you in to your Catalan account for the next 3 days. After that, log in at catalansoccer.com/account.)"]);
    $text = trim((string) preg_replace("/\n{3,}/", "\n\n", $text)) . "\n\nDon't want birthday ideas from us? Stop these emails: $stop\n";
    // HTML: the same words, with pictures where {megacards} and {kit} are
    $esc = fn (string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $tiles = function (array $items, bool $tall) use ($esc): string {
        $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 4px"><tr>';
        foreach ($items as $it) {
            $h .= '<td width="33%" valign="top" style="padding:4px;text-align:center;font-size:13px;color:#333">'
                . '<img src="' . $esc($it['img']) . '" alt="' . $esc($it['name']) . '" width="160" style="width:100%;max-width:160px;height:auto;border-radius:8px;display:block;margin:0 auto 6px">'
                . $esc($it['name']) . (isset($it['price']) ? '<br><b>' . $esc($it['price']) . '</b>' : '') . '</td>';
        }
        return $h . '</tr></table>';
    };
    $button = '<p style="text-align:center;margin:22px 0"><a href="' . $esc($link) . '" style="background:#c8102e;color:#ffffff;text-decoration:none;font-weight:bold;padding:14px 26px;border-radius:999px;display:inline-block;font-size:16px">Choose a present</a></p>'
        . '<p style="text-align:center;font-size:12px;color:#777;margin:-10px 0 18px">The button signs you in to your Catalan account for the next 3 days.</p>';
    $html = '';
    foreach (preg_split("/\n\s*\n/", trim($tpl)) as $para) {
        $para = trim($para);
        if ($para === '{megacards}' || $para === '{kit}' || $para === '{button}') {
            $html .= $para === '{button}' ? $button : ($para === '{megacards}' ? ($mega ? $tiles($mega['cards'], true) : '') : ($kit ? $tiles($kit, false) : ''));
            continue;
        }
        // A paragraph whose first line is short and has no full stop is a heading ("Catalan kit")
        $lines = explode("\n", $para);
        $out = '';
        if (count($lines) > 1 && mb_strlen($lines[0]) < 60 && !preg_match('/[.!?:,]$/', $lines[0])) {
            $out .= '<h2 style="font-size:18px;margin:20px 0 4px;color:#111">' . $esc(array_shift($lines)) . '</h2>';
        }
        $rest = implode("\n", $lines);
        $rest = strtr($esc($rest), [$esc('{megacards}') => '', $esc('{kit}') => '', $esc('{button}') => '']);
        foreach (['{megacards}' => $mega ? $tiles($mega['cards'], true) : '', '{kit}' => $kit ? $tiles($kit, false) : '', '{button}' => $button] as $ph => $rep) {
            if (str_contains($para, $ph)) {
                $rest .= $rep; // placeholder written on the same line as words
            }
        }
        $out .= '<p style="margin:0 0 12px;line-height:1.5">' . nl2br($rest, false) . '</p>';
        $html .= $out;
    }
    $html = '<!doctype html><html><body style="margin:0;background:#f4f4f6;font-family:Arial,Helvetica,sans-serif;color:#222">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:16px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden">'
        . '<tr><td style="background:#111;color:#fff;padding:14px 20px;font-weight:bold;letter-spacing:.5px">CATALAN SOCCER <span style="color:#f7c600">·</span> <span style="font-weight:normal">Birthday ideas</span></td></tr>'
        . '<tr><td style="padding:20px 22px 8px;font-size:15px">' . $html . '</td></tr>'
        . '<tr><td style="padding:12px 22px 18px;font-size:12px;color:#888;border-top:1px solid #eee">Catalan Soccer · Redcote Lane, Kirkstall, Leeds LS4 2AW · 07378 342588 · inbox@catalansoccer.com<br>'
        . 'Don\'t want birthday ideas from us? <a href="' . $esc($stop) . '" style="color:#888">Stop these emails</a>.</td></tr></table></td></tr></table></body></html>';
    return [$subject, $text, $html];
}

/** One email with a plain-text and an HTML part. */
function bday_mail(string $to, string $subject, string $text, string $html): bool
{
    if (ops_is_test()) {
        ops_test_outbox('email', $to, $subject, $text); // test copy: logged, never sent
        return true;
    }
    $from = (string) (bk_get('booking_from', 'bookings@catalansoccer.com') ?: 'bookings@catalansoccer.com');
    $b = 'b' . bin2hex(random_bytes(8));
    $headers = "From: Catalan Soccer <$from>\r\nReply-To: Catalan Soccer <inbox@catalansoccer.com>\r\nMIME-Version: 1.0\r\n"
        . "Content-Type: multipart/alternative; boundary=\"$b\"";
    $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
        . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b--\r\n";
    return ops_mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-f' . $from);
}

/** Sends one family's email and records it. $test sends to someone else (staff) without counting it as sent. */
function bday_send_group(array $group, array $cfg, ?string $testTo = null): array
{
    $c = $group[0];
    $fid = (int) $c['family_id'];
    $to = $testTo ?? (string) $c['to'];
    $link = $testTo ? PORTAL_SITE . '/account/shop' : portal_link($fid, (string) $c['to']) . '?to=shop';
    [$subject, $text, $html] = bday_compose($group, $cfg, $link, bday_stop_url($fid));
    if ($testTo) {
        $subject = '[Test] ' . $subject;
    }
    $ok = bday_mail($to, $subject, $text, $html);
    foreach ($group as $x) {
        try {
            Db::run('INSERT INTO bday_sent (child_id, family_id, birthday, kind, to_addr, ok, error, test) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE ok = VALUES(ok), error = VALUES(error), sent_at = NOW(), to_addr = VALUES(to_addr)',
                [(int) $x['child_id'], $fid, $x['birthday'], $x['kind'], $to, $ok ? 1 : 0, $ok ? null : 'mail() refused it', $testTo ? 1 : 0]);
        } catch (Throwable $e) {
            error_log('birthday email log: ' . $e->getMessage());
        }
    }
    if ($ok && !$testTo) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => null, 'author_name' => 'Ops',
            'body' => mb_substr("Email sent to $to: $subject (birthday on " . date('j M', strtotime($c['birthday'])) . ")\n\n" . str_replace($link, '[their sign-in link]', $text), 0, 4000)]);
    }
    return [$ok, $to, $subject];
}

/** Autopilot job: every morning from 9am, once a day. */
function bday_cycle(): ?array
{
    bday_tables();
    $cfg = bday_cfg();
    $today = date('Y-m-d');
    if (!$cfg['on'] || (int) date('G') < 9 || bk_get('bday_last_day', '') === $today) {
        return null;
    }
    bk_set('bday_last_day', $today);
    $sent = 0;
    $failed = 0;
    foreach (array_slice(bday_due($today, $cfg), 0, $cfg['max']) as $group) {
        try {
            [$ok] = bday_send_group($group, $cfg);
        } catch (Throwable $e) {
            error_log('birthday email: ' . $e->getMessage());
            $ok = false;
        }
        $ok ? $sent++ : $failed++;
    }
    bk_set('bday_last_run', date('Y-m-d H:i') . " sent $sent" . ($failed ? ", $failed failed" : ''));
    return $sent || $failed ? ['sent' => $sent, 'failed' => $failed] : null;
}

/* ---------------------------------------------------------------- pages */

/** GET /admin/birthday-email */
function bday_admin(): void
{
    Auth::require();
    bday_tables();
    $cfg = bday_cfg();
    $today = date('Y-m-d');
    $due = bday_due($today, $cfg);
    // The next 30 days: who goes when (the day their birthday is 6 weeks away, or today if they're already in the window)
    $coming = [];
    $sentSet = [];
    foreach (Db::all('SELECT child_id, birthday FROM bday_sent WHERE test = 0 AND birthday >= ?', [$today]) as $s) {
        $sentSet[(int) $s['child_id'] . '|' . $s['birthday']] = true;
    }
    foreach (bday_candidates($today, $cfg['to'], $cfg['from'] + 30, $cfg['cutoff']) as $c) {
        if (isset($sentSet[$c['child_id'] . '|' . $c['birthday']])) {
            continue;
        }
        $c['goes'] = $c['days'] <= $cfg['from'] ? $today : date('Y-m-d', strtotime($c['birthday'] . ' -' . $cfg['from'] . ' days'));
        $coming[] = $c;
    }
    usort($coming, fn ($a, $b) => [$a['goes'], $a['birthday']] <=> [$b['goes'], $b['birthday']]);
    $sample = $due[0] ?? ($coming ? [$coming[0]] : null);
    $preview = null;
    if ($sample) {
        $preview = bday_compose($sample, $cfg, PORTAL_SITE . '/account/shop', bday_stop_url((int) $sample[0]['family_id']));
    }
    $sent = Db::all("SELECT s.*, c.first_name, f.name AS family, f.legacy_id FROM bday_sent s JOIN children c ON c.id = s.child_id JOIN families f ON f.id = s.family_id
                     WHERE s.test = 0 AND s.sent_at >= NOW() - INTERVAL 60 DAY ORDER BY s.sent_at DESC LIMIT 300");
    // Orders placed by families after their birthday email, so the cards and kit get made in time
    $orders = [];
    foreach (Db::all("SELECT s.family_id, s.child_id, s.birthday, s.sent_at, c.first_name, f.name AS family, f.email, f.email2 FROM bday_sent s
                      JOIN children c ON c.id = s.child_id JOIN families f ON f.id = s.family_id WHERE s.test = 0 AND s.ok = 1 AND s.birthday >= ?", [$today]) as $s) {
        try {
            foreach (Db::all("SELECT ref, child_name, status, created_at FROM mega_card_orders WHERE created_at >= ? AND status IN ('paid', 'printed', 'collected')
                              AND (LOWER(email) IN (LOWER(?), LOWER(?)))", [$s['sent_at'], (string) $s['email'], (string) ($s['email2'] ?: '-')]) as $o) {
                $orders[] = $s + ['what' => 'Mega Card ' . $o['ref'] . ($o['child_name'] ? ' for ' . $o['child_name'] : ''), 'status' => $o['status'], 'ordered' => $o['created_at']];
            }
        } catch (Throwable $e) {
            // Mega Cards tables not there
        }
        foreach (Db::all("SELECT k.status, k.created_at, p.name FROM kit_orders k LEFT JOIN products p ON p.id = k.product_id WHERE k.family_id = ? AND k.created_at >= ?",
            [(int) $s['family_id'], $s['sent_at']]) as $o) {
            $orders[] = $s + ['what' => (string) ($o['name'] ?: 'Kit'), 'status' => $o['status'], 'ordered' => $o['created_at']];
        }
    }
    usort($orders, fn ($a, $b) => strcmp($a['birthday'], $b['birthday']));
    render('admin/birthday', [
        'title' => 'Birthday email', 'cfg' => $cfg, 'due' => $due, 'coming' => array_slice($coming, 0, 200), 'preview' => $preview, 'sample' => $sample,
        'sent' => $sent, 'orders' => $orders, 'stopped' => Db::all('SELECT o.*, f.name, f.legacy_id FROM bday_optout o JOIN families f ON f.id = o.family_id ORDER BY o.created_at DESC LIMIT 100'),
        'lastRun' => bk_get('bday_last_run', ''), 'noDob' => bday_missing_dob(),
    ]);
}

/** How many children in a class now have no date of birth (they can't get the email). */
function bday_missing_dob(): int
{
    return (int) Db::value("SELECT COUNT(DISTINCT c.id) FROM children c JOIN enrolments e ON e.child_id = c.id AND e.status = 'active' AND e.trial = 0
                            JOIN programmes p ON p.id = e.programme_id AND p.type = 'class' AND p.status IN ('live', 'pending') AND p.archived = 0
                            WHERE c.date_of_birth IS NULL OR c.date_of_birth < '1990-01-01'");
}

/** POST /admin/birthday-email: settings (admins). */
function bday_admin_save(): void
{
    Auth::require();
    if (!Auth::isAdmin()) {
        flash('Only an admin can change the birthday email.', 'bad');
        redirect('/admin/birthday-email');
    }
    $was = bday_cfg()['on'];
    bk_set('bday_on', input('on') ? '1' : '0');
    foreach (['from_days' => 42, 'to_days' => 28, 'cutoff_days' => 21] as $k => $d) {
        $v = (int) input($k, $d);
        bk_set('bday_' . $k, (string) max(1, min(120, $v)));
    }
    $subject = trim((string) input('subject', ''));
    $text = trim(str_replace("\r", '', (string) ($_POST['text'] ?? '')));
    bk_set('bday_subject', $subject === BDAY_SUBJECT ? '' : mb_substr($subject, 0, 150));
    bk_set('bday_text', $text === trim(BDAY_TEXT) ? '' : mb_substr($text, 0, 6000));
    foreach (BDAY_HANDOVER as $k => $d) {
        $v = trim((string) input($k, ''));
        bk_set('bday_' . $k, $v === $d ? '' : mb_substr($v, 0, 150));
    }
    bk_set('bday_kit_slugs', mb_substr(trim((string) input('kit_slugs', '')), 0, 300));
    audit('bday_settings', null, null, ['on' => input('on') ? 1 : 0]);
    $now = bday_cfg()['on'];
    flash($now && !$was ? 'Birthday emails are on. The first ones go from 9am tomorrow morning (or within 5 minutes, if it\'s after 9am now).' : ($was && !$now ? 'Birthday emails are off.' : 'Saved.'));
    redirect('/admin/birthday-email');
}

/** POST /admin/birthday-email/test: the next family's email, sent to the logged-in staff member. */
function bday_admin_test(): void
{
    Auth::require();
    $me = strtolower(trim((string) (Auth::user()['email'] ?? '')));
    if (!filter_var($me, FILTER_VALIDATE_EMAIL)) {
        flash('Your Ops login has no email address to send the test to.', 'bad');
        redirect('/admin/birthday-email');
    }
    $cfg = bday_cfg();
    $today = date('Y-m-d');
    $group = bday_due($today, $cfg)[0] ?? null;
    if (!$group) {
        $c = bday_candidates($today, 0, 120)[0] ?? null;
        $group = $c ? [$c] : null;
    }
    if (!$group) {
        flash('There\'s nobody with a birthday coming up to make a test from.', 'bad');
        redirect('/admin/birthday-email');
    }
    [$ok, $to] = bday_send_group($group, $cfg, $me);
    flash($ok ? "Test sent to $to (written for " . $group[0]['first_name'] . ').' : 'The test didn\'t send.', $ok ? 'ok' : 'bad');
    redirect('/admin/birthday-email');
}

/** POST /admin/birthday-email/stop: stop or restart a family (staff), by family id. */
function bday_admin_stop(): void
{
    Auth::require();
    bday_tables();
    $fid = (int) input('family_id', 0);
    if (input('restart') === '1') {
        Db::run('DELETE FROM bday_optout WHERE family_id = ?', [$fid]);
        flash('Birthday emails back on for that family.');
    } elseif ($fid) {
        Db::run('INSERT IGNORE INTO bday_optout (family_id, how, user_id) VALUES (?, ?, ?)', [$fid, 'staff', Auth::id()]);
        flash('That family won\'t get birthday emails.');
    }
    redirect('/admin/birthday-email#stopped');
}

/** GET /birthday-emails/stop/{fid}?s=sig: the link in the email (public). Asks first: email scanners open links. */
function bday_stop_page(int $fid): void
{
    bday_tables();
    $sig = preg_replace('/[^a-f0-9]/', '', (string) ($_GET['s'] ?? ''));
    $ok = bday_stop_ok($fid, $sig);
    $done = $ok && (bool) Db::value('SELECT 1 FROM bday_optout WHERE family_id = ?', [$fid]);
    render('birthday/stop', ['title' => 'Birthday emails', 'ok' => $ok, 'done' => $done, 'fid' => $fid, 'sig' => $sig], 'layout/public');
}

/** POST /birthday-emails/stop/{fid} */
function bday_stop_save(int $fid): void
{
    bday_tables();
    $sig = preg_replace('/[^a-f0-9]/', '', (string) ($_POST['s'] ?? ''));
    if (bday_stop_ok($fid, $sig) && Db::value('SELECT 1 FROM families WHERE id = ?', [$fid])) {
        Db::run('INSERT IGNORE INTO bday_optout (family_id, how) VALUES (?, ?)', [$fid, 'link']);
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => null, 'author_name' => 'Ops',
            'body' => 'Stopped birthday present emails (pressed "Stop these emails").']);
    }
    redirect('/birthday-emails/stop/' . $fid . '?s=' . $sig);
}
