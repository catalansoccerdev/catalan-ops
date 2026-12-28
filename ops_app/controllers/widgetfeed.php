<?php
declare(strict_types=1);

/*
 * GET /widget/summary — the totals behind Matt's iPhone Home Screen widget (21 Dec 2026).
 *
 * Matt agreed on 21 Dec that this page opens with no login, because a Home Screen widget can't sign in.
 * So it only ever holds business totals: no names, families, children, phone numbers or single invoices.
 * The figures are the dashboard's own (Members & classes, Money, Next term forecast, camp cash-up), so they match Ops.
 * Worked out at most every 5 minutes and kept in storage/widget_feed.json, so calling it often costs nothing.
 * To take it down: git revert the commit that added this file.
 */

const WIDGET_FEED_CACHE = APP_ROOT . '/storage/widget_feed.json';
const WIDGET_FEED_TTL = 300;

function api_widget(): void
{
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    $cached = is_file(WIDGET_FEED_CACHE) ? json_decode((string) @file_get_contents(WIDGET_FEED_CACHE), true) : null;
    if (is_array($cached) && is_array($cached['data'] ?? null) && time() - (int) ($cached['ts'] ?? 0) < WIDGET_FEED_TTL) {
        api_json($cached['data']);
    }
    $data = widget_feed_data();
    @file_put_contents(WIDGET_FEED_CACHE, json_encode(['ts' => time(), 'data' => $data]), LOCK_EX);
    api_json($data);
}

function widget_feed_data(): array
{
    $today = date('Y-m-d');
    $m = dash_panel_members();
    $money = dash_panel_money();
    $u = $money['unpaid'];
    $dd = $money['dd_failed'] ?? [];
    $term = $money['term'] ?? [];

    // Money in by week (Monday to Sunday), the last 8 weeks, this week last.
    $weeks = [];
    $mon = sales_monday($today);
    for ($i = 7; $i >= 0; $i--) {
        $from = date('Y-m-d', strtotime($mon . ' -' . (7 * $i) . ' days'));
        $to = date('Y-m-d', strtotime($from . ' +6 days'));
        $weeks[] = ['from' => $from, 'in' => round((float) Db::value(
            'SELECT COALESCE(SUM(amount), 0) FROM invoice_payments WHERE paid_on BETWEEN ? AND ?', [$from, $to]
        ), 2)];
    }

    $next = null;
    $f = function_exists('ap_forecast') ? ap_forecast() : ['key' => null];
    if (!empty($f['key'])) {
        $next = ['label' => (string) $f['label'], 'children' => (int) $f['kids'], 'families' => (int) $f['fams'],
            'value' => round((float) $f['net'], 2), 'paid' => round((float) $f['paid'], 2)];
    }

    // Camp money taken today (tills, card machine, online, vouchers), as on the cash-up page.
    $camp = null;
    if (function_exists('cashup_expected')) {
        $e = cashup_expected($today);
        $g = $e['groups'];
        $camp = round((float) $e['cash'] + (float) $g['card']['total'] + (float) $g['online']['total'] + (float) $g['ccv']['total'], 2);
    }

    return [
        'v' => 1,
        'at' => date('c'),
        'term' => (string) ($money['term_label'] ?? ''),
        'members' => [
            'children' => (int) $m['children'],
            'places' => (int) $m['places'],
            'classes' => (int) $m['classes'],
            'full' => (int) $m['full'],
            'fill' => $m['fill'] === null ? null : (int) $m['fill'],
            'spaces' => (int) $m['spaces'],
            'not_renewing' => (int) $m['not_renewing'],
            'new_month' => (int) $m['new_this_month'],
            'not_back' => $m['not_back'] === null ? null : (int) $m['not_back'],
        ],
        'next' => $next,
        'owed' => [
            'chase' => round((float) $u['chase']['owed'], 2),
            'chase_n' => (int) $u['chase']['n'],
            'dd_due' => round((float) $u['instalment']['owed'], 2),
            'dd_due_n' => (int) $u['instalment']['n'],
        ],
        'failed' => ['n' => (int) ($dd['n'] ?? 0), 'owed' => round((float) ($dd['owed'] ?? 0), 2)],
        'paid' => [
            'week' => round((float) $money['week'], 2),
            'month' => round((float) $money['month'], 2),
            'term' => round((float) ($term['paid'] ?? 0), 2),
            'term_raised' => round((float) ($term['raised'] ?? 0), 2),
        ],
        'weeks' => $weeks,
        'camp_today' => $camp,
        'collect' => widget_collect_term(),
    ];
}

/**
 * The term whose class money is coming in (28 Dec 2026, Matt): this term until its weekly classes have all finished,
 * then the next term, so a Direct Debit run for next term shows as soon as it's recorded.
 * Money = invoices on that term's weekly classes (not Paid Lapse, New Members or other lists): raised and paid so far.
 */
function widget_collect_term(): array
{
    $today = date('Y-m-d');
    $re = '/' . (defined('AP_REAL_CLASS') ? AP_REAL_CLASS : '^[A-Za-z]{1,3}[0-9]+[.]') . '/';
    $classes = fn(string $from, string $to) => array_values(array_filter(
        rollover_source_classes($from, $to), fn($p) => preg_match($re, (string) $p['name']) === 1
    ));
    [$from, $to, $label] = term_range($today);
    $list = $classes($from, $to);
    $ends = array_filter(array_map(fn($p) => (string) ($p['ends_on'] ?? ''), $list));
    if (($ends ? max($ends) : $to) < $today) {
        [$from, $to, $label] = term_range(date('Y-m-d', strtotime($to . ' +1 day')));
        $list = $classes($from, $to);
    }
    $sum = ['n' => 0, 'raised' => 0, 'paid' => 0];
    $ids = array_map(fn($p) => (int) $p['id'], $list);
    if ($ids) {
        $sum = Db::one(
            "SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS raised, COALESCE(SUM(paid_amount), 0) AS paid
             FROM invoices WHERE status <> 'void' AND programme_id IN (" . implode(',', $ids) . ')'
        ) ?: $sum;
    }
    return ['label' => $label, 'from' => $from, 'classes' => count($ids), 'n' => (int) $sum['n'],
        'raised' => round((float) $sum['raised'], 2), 'paid' => round((float) $sum['paid'], 2)];
}
