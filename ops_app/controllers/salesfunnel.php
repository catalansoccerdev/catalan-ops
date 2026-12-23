<?php
declare(strict_types=1);

/*
 * Sales funnel (23 Dec 2026, Matt: improvement list item 6, "sales funnel by source and salesperson").
 *
 * Every new family who got in touch in the period (a class enquiry: website form, Meta ad, an online booking, or a
 * sale logged from a call, walk-in, referral…) and how far they got:
 *   enquiry → contacted (a call logged; the automatic text is counted separately) → trial / booked → member,
 * with how long each step took, split by where they came from and who handled them (the seller on the sale, else
 * whoever made the first call). Families who already had a paid class place when they got in touch aren't new
 * enquiries, so they're left out; camp enquiries are left out too.
 *
 * Reads only: web_enquiries, online_bookings, sales, calls, lead_sms, enrolments. Page: Reports → Sales funnel.
 */

const SF_STAGES = ['enquiry' => 'Enquired', 'contacted' => 'Contacted', 'trial' => 'Trial / booked', 'member' => 'Member'];

/** Every new family who got in touch between two dates, with what happened next. */
function sf_rows(string $from, string $to): array
{
    $fam = []; // family id => first touch
    $touch = function (int $fid, string $at, string $source, string $how) use (&$fam) {
        if ($fid <= 0) {
            return;
        }
        if (!isset($fam[$fid]) || $at < $fam[$fid]['at']) {
            $fam[$fid] = ['family_id' => $fid, 'at' => $at, 'source' => $source, 'how' => $how];
        }
    };
    $metaType = defined('META_FORM_TYPE') ? META_FORM_TYPE : 'Meta Ads';
    try {
        foreach (Db::all("SELECT family_id, received_at, form_type, lead_type, meta_lead_id FROM web_enquiries
                          WHERE family_id IS NOT NULL AND outcome IN ('new_family', 'existing_family') AND received_at BETWEEN ? AND ?", [$from . ' 00:00:00', $to . ' 23:59:59']) as $w) {
            if (preg_match('/camp/i', (string) $w['form_type'] . ' ' . (string) $w['lead_type'])) {
                continue;
            }
            $meta = !empty($w['meta_lead_id']) || (string) $w['form_type'] === $metaType;
            $touch((int) $w['family_id'], (string) $w['received_at'], $meta ? 'Meta ad' : 'Website form', $meta ? 'Meta lead form' : 'Website enquiry form');
        }
    } catch (Throwable $e) {
        error_log('funnel: web_enquiries: ' . $e->getMessage());
    }
    try {
        foreach (Db::all("SELECT family_id, created_at FROM online_bookings WHERE family_id IS NOT NULL AND status <> 'details' AND created_at BETWEEN ? AND ?",
            [$from . ' 00:00:00', $to . ' 23:59:59']) as $b) {
            $touch((int) $b['family_id'], (string) $b['created_at'], 'Online booking', 'Booked online');
        }
    } catch (Throwable $e) {
        error_log('funnel: online_bookings: ' . $e->getMessage());
    }
    // Sales logged with no enquiry before them (phone, walk-in, referral, sibling…): the sale is the first touch
    foreach (Db::all("SELECT family_id, sale_date, source, created_at FROM sales WHERE family_id IS NOT NULL AND sale_date BETWEEN ? AND ?", [$from, $to]) as $s) {
        $src = trim((string) $s['source']);
        $at = (string) $s['sale_date'] . ' ' . substr((string) $s['created_at'], 11, 8);
        if (!isset($fam[(int) $s['family_id']])) {
            $touch((int) $s['family_id'], $at, $src !== '' ? ($src === 'META' ? 'Meta ad' : ($src === 'Website' ? 'Website form' : $src)) : 'Not recorded', 'Sale logged');
        }
    }
    if (!$fam) {
        return [];
    }
    $ids = implode(',', array_keys($fam));
    // Already a member when they got in touch (an extra class, a sibling enquiry…): not a new enquiry
    $existing = [];
    foreach (Db::all("SELECT e.family_id, MIN(e.created_at) AS first_paid FROM enrolments e
                      WHERE e.family_id IN ($ids) AND e.trial = 0 GROUP BY e.family_id") as $r) {
        $existing[(int) $r['family_id']] = (string) $r['first_paid'];
    }
    $names = [];
    foreach (Db::all("SELECT id, name, legacy_id, membership_status FROM families WHERE id IN ($ids)") as $r) {
        $names[(int) $r['id']] = $r;
    }
    $calls = [];
    foreach (Db::all("SELECT family_id, called_at, caller_name, user_id, outcome FROM calls WHERE family_id IN ($ids) AND called_at >= ? ORDER BY called_at", [$from . ' 00:00:00']) as $c) {
        $calls[(int) $c['family_id']][] = $c;
    }
    $texts = [];
    try {
        foreach (Db::all("SELECT family_id, MIN(sent_at) AS sent_at FROM lead_sms WHERE family_id IN ($ids) AND sent_at IS NOT NULL GROUP BY family_id") as $t) {
            $texts[(int) $t['family_id']] = (string) $t['sent_at'];
        }
    } catch (Throwable $e) {
        // no automatic texts yet
    }
    $sales = [];
    foreach (Db::all("SELECT * FROM sales WHERE family_id IN ($ids) AND sale_date >= ? ORDER BY sale_date, id", [date('Y-m-d', strtotime($from . ' -1 day'))]) as $s) {
        $sales[(int) $s['family_id']][] = $s;
    }
    $trialPlaces = [];
    $paidPlaces = [];
    foreach (Db::all("SELECT family_id, trial, trial_on, created_at, joined_on FROM enrolments WHERE family_id IN ($ids) AND created_at >= ?", [$from . ' 00:00:00']) as $e) {
        if ((int) $e['trial'] === 1) {
            $d = (string) ($e['trial_on'] ?: substr((string) $e['created_at'], 0, 10));
            $trialPlaces[(int) $e['family_id']] = min($trialPlaces[(int) $e['family_id']] ?? $d, $d);
        } else {
            $d = substr((string) $e['created_at'], 0, 10);
            $paidPlaces[(int) $e['family_id']] = min($paidPlaces[(int) $e['family_id']] ?? $d, $d);
        }
    }
    $bookings = [];
    try {
        foreach (Db::all("SELECT family_id, status, held_at, confirmed_at FROM online_bookings WHERE family_id IN ($ids) AND created_at >= ?", [$from . ' 00:00:00']) as $b) {
            $bookings[(int) $b['family_id']][] = $b;
        }
    } catch (Throwable $e) {
        // no online bookings table
    }
    $users = [];
    foreach (Db::all('SELECT id, name FROM users') as $u) {
        $users[(int) $u['id']] = (string) $u['name'];
    }

    $rows = [];
    foreach ($fam as $fid => $f) {
        $at = $f['at'];
        $day = substr($at, 0, 10);
        if (isset($existing[$fid]) && $existing[$fid] < date('Y-m-d H:i:s', strtotime($at . ' -1 day'))) {
            continue; // already had a paid place before they got in touch
        }
        $r = $f + ['name' => $names[$fid]['name'] ?? '?', 'cs' => $names[$fid]['legacy_id'] ?? null, 'status' => $names[$fid]['membership_status'] ?? '',
            'contacted' => null, 'trial' => null, 'member' => null, 'lost' => null, 'lost_why' => '', 'seller' => '', 'first_caller' => '', 'calls' => 0];
        foreach ($calls[$fid] ?? [] as $c) {
            if ((string) $c['called_at'] < $at) {
                continue;
            }
            $r['calls']++;
            if ($r['contacted'] === null) {
                $r['contacted'] = (string) $c['called_at'];
                $r['first_caller'] = trim((string) ($c['caller_name'] ?: ($users[(int) $c['user_id']] ?? '')));
            }
        }
        // The automatic text isn't a conversation: it's counted on its own, and "contacted" means a call
        $r['texted'] = isset($texts[$fid]) && $texts[$fid] >= $at;
        foreach ($sales[$fid] ?? [] as $s) {
            if ((string) $s['sale_date'] < date('Y-m-d', strtotime($day . ' -1 day'))) {
                continue;
            }
            $r['seller'] = (string) $s['seller'] ?: $r['seller'];
            if ($s['outcome'] === 'trial' || !empty($s['trial_on'])) {
                $d = (string) (($s['trial_on'] ?? null) ?: $s['sale_date']);
                $r['trial'] = $r['trial'] ? min($r['trial'], $d) : $d;
            }
            if ($s['outcome'] === 'converted') {
                $d = (string) ($s['converted_on'] ?? '') ?: (string) $s['sale_date'];
                $r['member'] = $r['member'] ? min($r['member'], $d) : $d;
            }
            if (in_array($s['outcome'], ['lost', 'failed_trial'], true)) {
                $r['lost'] = (string) $s['sale_date'];
                $r['lost_why'] = $s['outcome'] === 'failed_trial' ? 'Failed trial' : 'Lost';
                if ($s['outcome'] === 'failed_trial') {
                    $r['trial'] = $r['trial'] ?: (string) $s['sale_date'];
                }
            }
        }
        if (isset($trialPlaces[$fid]) && $trialPlaces[$fid] >= date('Y-m-d', strtotime($day . ' -1 day'))) {
            $r['trial'] = $r['trial'] ? min($r['trial'], $trialPlaces[$fid]) : $trialPlaces[$fid];
        }
        if (isset($paidPlaces[$fid]) && $paidPlaces[$fid] >= date('Y-m-d', strtotime($day . ' -1 day'))) {
            $r['member'] = $r['member'] ? min($r['member'], $paidPlaces[$fid]) : $paidPlaces[$fid];
        }
        foreach ($bookings[$fid] ?? [] as $b) {
            if ($b['held_at'] || $b['confirmed_at']) {
                $d = substr((string) ($b['held_at'] ?: $b['confirmed_at']), 0, 10);
                $r['trial'] = $r['trial'] ? min($r['trial'], $d) : $d; // booked a place online
            }
        }
        if ($r['member']) {
            $r['lost'] = null; // a failed trial who joined later still counts as a member
            $r['trial'] = $r['trial'] ?: $r['member'];
        }
        // Time to first contact only from a logged call or text; someone who got further was contacted, but we don't know when
        $r['hours_to_contact'] = $r['contacted'] ? max(0, (strtotime($r['contacted']) - strtotime($at)) / 3600) : null;
        if ($r['contacted'] === null && ($r['trial'] || $r['member'])) {
            $r['contacted'] = $r['trial'] ?: $r['member'];
        }
        $r['seller'] = $r['seller'] !== '' ? $r['seller'] : ($r['first_caller'] !== '' ? $r['first_caller'] : 'Nobody yet');
        $r['days_to_member'] = $r['member'] ? max(0, (strtotime($r['member']) - strtotime($day)) / 86400) : null;
        $r['stage'] = $r['member'] ? 'member' : ($r['trial'] ? 'trial' : ($r['contacted'] ? 'contacted' : 'enquiry'));
        $r['month'] = substr($day, 0, 7);
        $rows[] = $r;
    }
    usort($rows, fn ($a, $b) => strcmp($b['at'], $a['at']));
    return $rows;
}

/** Whether sales has the trial_on / converted_on columns (added 30 Nov 2026 for converting trials). */
function sf_has_trial_cols(): bool
{
    static $has = null;
    if ($has === null) {
        $cols = array_column(Db::all('SHOW COLUMNS FROM sales'), 'Field');
        $has = in_array('trial_on', $cols, true) && in_array('converted_on', $cols, true);
    }
    return $has;
}

function sf_median(array $xs): ?float
{
    $xs = array_values(array_filter($xs, fn ($x) => $x !== null));
    if (!$xs) {
        return null;
    }
    sort($xs);
    $n = count($xs);
    return $n % 2 ? (float) $xs[intdiv($n, 2)] : ((float) $xs[$n / 2 - 1] + (float) $xs[$n / 2]) / 2;
}

/** Totals for a group of rows. */
function sf_sum(array $rows): array
{
    $n = count($rows);
    return [
        'n' => $n,
        'contacted' => count(array_filter($rows, fn ($r) => $r['contacted'] !== null)),
        'trial' => count(array_filter($rows, fn ($r) => $r['trial'] !== null)),
        'member' => count(array_filter($rows, fn ($r) => $r['member'] !== null)),
        'lost' => count(array_filter($rows, fn ($r) => $r['lost'] !== null)),
        'texted' => count(array_filter($rows, fn ($r) => !empty($r['texted']))),
        'hours' => sf_median(array_column($rows, 'hours_to_contact')),
        'days' => sf_median(array_column($rows, 'days_to_member')),
    ];
}

/** Rows grouped by a field, biggest first. */
function sf_by(array $rows, string $field): array
{
    $g = [];
    foreach ($rows as $r) {
        $g[(string) ($r[$field] ?: '—')][] = $r;
    }
    $out = array_map('sf_sum', $g);
    uasort($out, fn ($a, $b) => $b['n'] <=> $a['n']);
    return $out;
}

/** Months in order, labelled "Dec 2026". */
function sf_months(array $g): array
{
    ksort($g);
    $out = [];
    foreach ($g as $k => $v) {
        $out[preg_match('/^\d{4}-\d{2}$/', (string) $k) ? date('M Y', strtotime($k . '-01')) : $k] = $v;
    }
    return $out;
}

/** Trials logged on the sales tracker in the period, and how many became members (by seller). */
function sf_trials(string $from, string $to): array
{
    $out = [];
    $sql = sf_has_trial_cols()
        ? "SELECT seller, outcome, sale_date, family_id FROM sales WHERE (outcome IN ('trial', 'failed_trial') OR trial_on IS NOT NULL) AND COALESCE(trial_on, sale_date) BETWEEN ? AND ?"
        : "SELECT seller, outcome, sale_date, family_id FROM sales WHERE outcome IN ('trial', 'failed_trial') AND sale_date BETWEEN ? AND ?";
    foreach (Db::all($sql, [$from, $to]) as $s) {
        $who = (string) $s['seller'] ?: '—';
        $out[$who] ??= ['trials' => 0, 'members' => 0, 'failed' => 0, 'open' => 0];
        $out[$who]['trials']++;
        // Before 30 Nov a trial and the member sale were logged separately: a member sale for the family afterwards counts
        if ($s['outcome'] === 'trial' && $s['family_id'] && Db::value("SELECT 1 FROM sales WHERE family_id = ? AND outcome = 'converted' AND sale_date >= ? LIMIT 1", [(int) $s['family_id'], $s['sale_date']])) {
            $s['outcome'] = 'converted';
        }
        if ($s['outcome'] === 'converted') {
            $out[$who]['members']++;
        } elseif ($s['outcome'] === 'failed_trial') {
            $out[$who]['failed']++;
        } else {
            $out[$who]['open']++;
        }
    }
    uasort($out, fn ($a, $b) => $b['trials'] <=> $a['trials']);
    return $out;
}

/** GET /reports/funnel?from=&to= */
function report_funnel(): void
{
    Auth::require();
    $to = valid_date((string) input('to', '')) ? (string) input('to') : date('Y-m-d');
    $from = valid_date((string) input('from', '')) ? (string) input('from') : date('Y-m-d', strtotime($to . ' -90 days'));
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    $rows = sf_rows($from, $to);
    $open = array_values(array_filter($rows, fn ($r) => !$r['member'] && !$r['lost']));
    render('reports/funnel', [
        'title' => 'Sales funnel', 'from' => $from, 'to' => $to, 'rows' => $rows, 'all' => sf_sum($rows),
        'bySource' => sf_by($rows, 'source'), 'bySeller' => sf_by($rows, 'seller'), 'byMonth' => sf_months(sf_by($rows, 'month')),
        'trials' => sf_trials($from, $to), 'open' => $open,
    ]);
}

/** GET /reports/funnel/csv */
function report_funnel_csv(): void
{
    Auth::require();
    $to = valid_date((string) input('to', '')) ? (string) input('to') : date('Y-m-d');
    $from = valid_date((string) input('from', '')) ? (string) input('from') : date('Y-m-d', strtotime($to . ' -90 days'));
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sales-funnel-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Got in touch', 'Family', 'CS number', 'Came from', 'How', 'Handled by', 'First contact', 'Hours to first contact', 'Trial or booked', 'Member', 'Days to member', 'Lost', 'Stage now']);
    foreach (sf_rows($from, $to) as $r) {
        fputcsv($out, [substr($r['at'], 0, 16), $r['name'], $r['cs'] ? 'CS' . (int) $r['cs'] : '', $r['source'], $r['how'], $r['seller'], (string) $r['contacted'],
            $r['hours_to_contact'] !== null ? round($r['hours_to_contact'], 1) : '', (string) $r['trial'], (string) $r['member'],
            $r['days_to_member'] !== null ? round($r['days_to_member']) : '', $r['lost'] ? $r['lost_why'] . ' ' . $r['lost'] : '', SF_STAGES[$r['stage']]]);
    }
    fclose($out);
    exit;
}
