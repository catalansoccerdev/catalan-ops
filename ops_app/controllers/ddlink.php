<?php
declare(strict_types=1);

/*
 * 18 Nov 2026 (Matt): "Send DD link" button on the family account. Replaces the automatic Direct Debit chase texts
 * (switched off on Reports > Autopilot), because some families need chasing and some have only just been spoken to.
 * One click texts the parent their Smart Debit sign-up link with their CS reference, and leaves a note on the account.
 * Also: tick boxes on the DD file's "Left out of the file" list to text several families at once (dd_export_bulk).
 * Wording: SMS templates, "Direct Debit chase (automatic)". Uses the helpers in controllers/autopilot.php.
 */

/**
 * The Direct Debit reference for a new mandate. First DD: CS + their number. After a cancelled DD (DD status CXL/CX, or
 * "Canx DD" in their status) Smart Debit needs a fresh reference, so it moves to the next letter after the highest one
 * they've had for that number: CS -> BCS -> CCS -> DCS … Otherwise the highest reference they already have is reused
 * (e.g. a reference saved but never set up). Returns [ref, why].
 */
function ddlink_ref(array $f): array
{
    $num = (int) ($f['legacy_id'] ?? 0);
    if ($num <= 0) {
        return ['', ''];
    }
    $best = null; // highest letter used for this number: '' = plain CS, 'B', 'C' …
    foreach (Db::all("SELECT t.name FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.related_type = 'family' AND tg.related_id = ?", [(int) $f['id']]) as $t) {
        if (preg_match('/\b([A-H]?)CS\s?C?0*(\d{4,6})\b/i', (string) $t['name'], $m) && (int) $m[2] === $num) {
            $l = strtoupper($m[1]);
            if ($best === null || strcmp($l, $best) > 0) {
                $best = $l;
            }
        }
    }
    $cancelled = in_array(strtoupper((string) ($f['dd_status'] ?? '')), ['CXL', 'CX'], true) || stripos((string) ($f['membership_status'] ?? ''), 'canx dd') !== false;
    if ($best === null) {
        return $cancelled ? ['BCS' . $num, 'cancelled DD with no reference saved: next reference BCS'] : ['CS' . $num, ''];
    }
    if (!$cancelled) {
        return [$best . 'CS' . $num, $best === '' ? '' : 'their saved reference'];
    }
    $next = $best === '' ? 'B' : chr(ord($best) + 1);
    if ($next > 'H') {
        return [$best . 'CS' . $num, 'no letters left: check the reference with Smart Debit'];
    }
    return [$next . 'CS' . $num, 'their ' . $best . 'CS' . $num . ' Direct Debit was cancelled, so this is a new reference'];
}

function ddlink_info(array $family): array
{
    $last = Db::value(
        "SELECT created_at FROM notes WHERE related_type = 'family' AND related_id = ? AND (body LIKE 'Direct Debit link sent%' OR body LIKE 'Direct Debit chase text%') ORDER BY id DESC LIMIT 1",
        [(int) $family['id']]
    );
    [$ref, $why] = ddlink_ref($family);
    return [
        'to' => function_exists('ap_mobile') ? ap_mobile($family) : '',
        'cs' => $ref,
        'why' => $why,
        'last' => $last ? (string) $last : null,
    ];
}

/** The text a family would get. */
function ddlink_body(array $f): string
{
    $kids = array_filter(array_map(fn ($r) => ap_first((string) $r['first_name'], ''), Db::all(
        "SELECT DISTINCT c.first_name FROM children c JOIN enrolments e ON e.child_id = c.id AND e.status = 'active'
         JOIN programmes p ON p.id = e.programme_id AND p.archived = 0 AND p.status IN ('live','pending')
         WHERE c.family_id = ? ORDER BY c.first_name",
        [(int) $f['id']]
    )));
    $cs = ddlink_info($f)['cs'];
    return ap_fit(ap_tpl(AP_DD_TPL, AP_DD_DEFAULT), [
        'parent' => ap_first((string) $f['name']), 'child' => implode(' & ', $kids) ?: 'your child',
        'link' => AP_DD_LINK . $cs, 'ref' => $cs,
    ], AP_DD_SHORT);
}

/** Text one family their link. Returns [ok, message]. */
function ddlink_send(array $f, ?string $body = null): array
{
    $i = ddlink_info($f);
    if ($i['cs'] === '' && ($body === null || trim($body) === '')) {
        return [false, 'no CS number yet, so no Direct Debit reference to send'];
    }
    if ($i['to'] === '') {
        return [false, 'no mobile number on the account'];
    }
    if (!sms_ready()) {
        return [false, 'texts are not set up yet (Admin > SMS)'];
    }
    $body = $body !== null && trim($body) !== '' ? trim($body) : ddlink_body($f);
    $r = sms_send([['to' => $i['to'], 'body' => $body]]);
    if (empty($r['ok'])) {
        return [false, 'text not sent: ' . (string) ($r['error'] ?? 'unknown error')];
    }
    $who = trim((string) (Auth::user()['name'] ?? ''));
    Db::insert('notes', ['related_type' => 'family', 'related_id' => (int) $f['id'], 'author_name' => $who !== '' ? $who : 'Ops',
        'body' => 'Direct Debit link sent by text to ' . $i['to'] . ': "' . $body . '"']);
    audit('dd_link_sent', 'family', (int) $f['id'], ['to' => $i['to'], 'ref' => $i['cs']]);
    return [true, 'texted to ' . $i['to'] . ' (ref ' . $i['cs'] . ')'];
}

/** POST /families/{id}/dd-link */
function families_dd_link(int $id): void
{
    Auth::require();
    $f = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $body = mb_substr(str_replace("\r", '', (string) input('body', '')), 0, 612);
    [$ok, $msg] = ddlink_send($f, $body);
    if (!$ok) {
        flash('Direct Debit link not sent: ' . $msg . '.', 'bad');
        redirect("/families/$id/dd-link");
    }
    flash($ok ? 'Direct Debit link ' . $msg . '.' : 'Direct Debit link not sent: ' . $msg . '.', $ok ? 'ok' : 'bad');
    redirect("/families/$id");
}

/** POST /invoices/dd-export/bulk — ticked families on the DD file's "Left out" list: text them, or send each their DD link. */
function dd_export_bulk(): void
{
    Auth::require();
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) input('ids', [])))));
    $back = (string) input('back', '');
    if (!str_starts_with($back, '/invoices/dd-export')) {
        $back = '/invoices/dd-export';
    }
    if (!$ids) {
        flash('Tick at least one family first.', 'bad');
        redirect($back);
    }
    $action = (string) input('action', '');
    if ($action === 'sms') {
        sms_compose($ids, $back);
    }
    $fams = Db::all('SELECT * FROM families WHERE id IN (' . implode(',', $ids) . ') ORDER BY name');
    if ($action === 'ddlinks_send') {
        $sent = 0;
        $fail = [];
        foreach ($fams as $f) {
            [$ok, $msg] = ddlink_send($f);
            if ($ok) {
                $sent++;
            } else {
                $fail[] = $f['name'] . ': ' . $msg;
            }
        }
        flash('Direct Debit link texted to ' . $sent . ' famil' . ($sent === 1 ? 'y' : 'ies') . '.' . ($fail ? ' Not sent: ' . implode('; ', $fail) . '.' : ''), $fail ? 'warn' : 'ok');
        redirect($back);
    }
    $rows = array_map(fn ($f) => ['f' => $f, 'i' => ddlink_info($f)], $fams);
    $sample = null;
    foreach ($rows as $r) {
        if ($r['i']['to'] !== '' && $r['i']['cs'] !== '') {
            $sample = ddlink_body($r['f']);
            break;
        }
    }
    render('invoices/dd_links_confirm', ['rows' => $rows, 'back' => $back, 'sample' => $sample, 'title' => 'Send Direct Debit links']);
}


/** GET /families/{id}/dd-link — the Direct Debit text filled in for this family, to check or change before sending. */
function families_dd_link_form(int $id): void
{
    Auth::require();
    $f = Db::one('SELECT * FROM families WHERE id = ?', [$id]) ?? not_found();
    $i = ddlink_info($f);
    render('families/dd_link_form', ['family' => $f, 'i' => $i, 'body' => $i['cs'] !== '' ? ddlink_body($f) : '', 'title' => 'Send Direct Debit link']);
}
