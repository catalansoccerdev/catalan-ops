<?php
declare(strict_types=1);

/*
 * Profit and loss by month and area (23 Dec 2026, Matt). Reports → Profit and loss, /reports/pl.
 *
 * Who: Ben and Matt only (setting pl_user_ids, default "1,5"). Nobody else sees the page or its tab; they get
 * "not found". Not in the nightly check either, because that goes to inbox@ and GitHub.
 *
 * Income (what each month earned):
 *   - Classes: class invoices (not void) spread over the term by the class's sessions in each month
 *     (weekly from starts_on to ends_on on the class's weekday, skipping closed dates). Unlinked invoices with a
 *     term in the description, e.g. "(Sep-Dec 2026)", are spread over that term by days.
 *   - Camps: camp bookings paid, on the camp day. 1-1s: booked sessions, on the day.
 *   - Kit: online shop orders (paid date) and staff kit orders (order date). Mega Cards: paid orders.
 *   - Masterclass: payments in (not ignored). Other: any other invoice, by its date.
 * Costs:
 *   - Coach pay: class rota (counted from the wages start, 2 Nov 2026), camp days and 1-1s (their staff extras),
 *     bonuses, admin days and other staff extras.
 *   - Kit at cost (adult or junior cost from the Reebok order book, plus £2.50 per badge) and Mega Cards at the print cost.
 *   - Card fees from Stripe.
 *   - Costs Ben or Matt add: one-off on a date (a staff night out), spread over the dates it covers (six weeks of
 *     Goals pitches paid each half term) or every month (a salary, software).
 * Tables: pl_costs (made on first use); products.cost_price (added on first use).
 */

const PL_AREAS = ['classes' => 'Classes', 'camps' => 'Camps', 'one2one' => '1-1s', 'kit' => 'Kit', 'mega' => 'Mega Cards',
    'masterclass' => 'Masterclass', 'other' => 'Other', 'running' => 'Running costs'];
const PL_INCOME_AREAS = ['classes', 'camps', 'one2one', 'kit', 'mega', 'masterclass', 'other'];
const PL_COST_KINDS = ['once' => 'One-off', 'spread' => 'Spread over dates', 'monthly' => 'Every month'];

/** Ben and Matt (user ids in setting pl_user_ids). */
function pl_allowed(): bool
{
    $id = Auth::id();
    if (!$id) {
        return false;
    }
    $ids = array_map('intval', array_filter(array_map('trim', explode(',', (string) setting('pl_user_ids', '1,5')))));
    return in_array($id, $ids, true);
}

function pl_require(): void
{
    Auth::require();
    if (!pl_allowed()) {
        not_found(); // the page doesn't exist for anyone else
    }
}

function pl_tables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    Db::run("CREATE TABLE IF NOT EXISTS pl_costs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        area VARCHAR(12) NOT NULL DEFAULT 'running',
        label VARCHAR(120) NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        kind VARCHAR(8) NOT NULL DEFAULT 'once',
        from_date DATE NOT NULL,
        to_date DATE NULL,
        note VARCHAR(255) NULL,
        user_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        deleted_at DATETIME NULL,
        KEY k_dates (from_date, to_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Kit cost prices (23 Dec 2026, Matt): the Reebok order book has an adult and a junior cost per garment, plus
    // £2.50 for each badge we put on. cost_price = adult cost, cost_youth = junior cost, badges = badges per item.
    $cols = array_column(Db::all('SHOW COLUMNS FROM products'), 'Field');
    if (!in_array('cost_price', $cols, true)) {
        Db::run('ALTER TABLE products ADD COLUMN cost_price DECIMAL(8,2) NULL');
    }
    if (!in_array('cost_youth', $cols, true)) {
        Db::run('ALTER TABLE products ADD COLUMN cost_youth DECIMAL(8,2) NULL');
    }
    if (!in_array('badges', $cols, true)) {
        Db::run('ALTER TABLE products ADD COLUMN badges TINYINT UNSIGNED NULL');
        // Starting guess from the kit branding (club-kit notes): crest + CATALAN on the tee, ¼ zip and tracksuit;
        // one on the hat, cap, bag and bottle; none on shorts, socks and the base layer. Matt checks them on the page.
        foreach (['catalan-training-tee' => 2, 'catalan-quarter-zip' => 2, 'catalan-match-tracksuit' => 2, 'catalan-beanie' => 1, 'catalan-cap' => 1,
                     'catalan-drawstring-bag' => 1, 'catalan-drinks-bottle' => 1, 'catalan-shorts' => 0, 'catalan-odd-socks' => 0, 'catalan-base-layer' => 0] as $slug => $n) {
            Db::run('UPDATE products SET badges = ? WHERE shop_slug = ? AND badges IS NULL', [$n, $slug]);
        }
    }
}

function pl_start(): string
{
    $s = (string) setting('pl_start', '2026-11');
    return preg_match('/^\d{4}-\d{2}$/', $s) ? $s : '2026-11';
}

/** Months 'Y-m' from $a to $b. */
function pl_months(string $a, string $b): array
{
    $out = [];
    for ($t = strtotime("$a-01"); $t <= strtotime("$b-01") && count($out) < 36; $t = strtotime('+1 month', $t)) {
        $out[] = date('Y-m', $t);
    }
    return $out;
}

/** Share an amount across months by how many of $dates fall in each month. */
function pl_by_dates(array $dates): array
{
    $w = [];
    foreach ($dates as $d) {
        $m = substr($d, 0, 7);
        $w[$m] = ($w[$m] ?? 0) + 1;
    }
    $n = array_sum($w);
    return $n ? array_map(fn ($v) => $v / $n, $w) : [];
}

/** Share across months by days between two dates (inclusive). */
function pl_by_days(string $from, string $to): array
{
    if ($to < $from) {
        $to = $from;
    }
    $w = [];
    $total = 0;
    for ($t = strtotime($from); $t <= strtotime($to); $t = strtotime('first day of next month', $t)) {
        $mEnd = min(strtotime(date('Y-m-t', $t)), strtotime($to));
        $days = (int) round(($mEnd - $t) / 86400) + 1;
        $w[date('Y-m', $t)] = $days;
        $total += $days;
    }
    return $total ? array_map(fn ($v) => $v / $total, $w) : [];
}

/** The term dates in a label like "(Sep-Dec 2026)" or "Jan-Mar 2027". */
function pl_term_in(string $text): ?array
{
    if (!preg_match('/\b(Jan|Apr|Sep)[a-z]*\s*[-–]\s*(Mar|Jul|Aug|Dec)[a-z]*\s+(20\d\d)\b/i', $text, $m)) {
        return null;
    }
    $y = (int) $m[3];
    return match (strtolower(substr($m[1], 0, 3))) {
        'jan' => ["$y-01-04", "$y-03-31"],
        'apr' => ["$y-04-14", "$y-07-20"],
        default => ["$y-09-07", "$y-12-19"],
    };
}

/** How a class's fee is shared across months: its sessions (weekday from the name), else its dates by day. */
function pl_class_weights(array $p, ?string $fallback): array
{
    static $cache = [];
    $key = (int) $p['id'];
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $from = $p['starts_on'] ?: null;
    $to = $p['ends_on'] ?: null;
    if (!$from || !$to) {
        $t = pl_term_in((string) $p['name']);
        $from = $from ?: ($t[0] ?? null);
        $to = $to ?: ($t[1] ?? null);
    }
    if (!$from || !$to) {
        return $cache[$key] = $fallback ? [substr($fallback, 0, 7) => 1.0] : [];
    }
    $days = ['monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6, 'sunday' => 7];
    $dow = null;
    if (preg_match('/\b(monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b/i', (string) $p['name'], $m)) {
        $dow = $days[strtolower($m[1])];
    } elseif (is_numeric($p['day_of_week'] ?? null)) {
        $dow = (int) $p['day_of_week'] ?: 7;
    }
    if ($dow) {
        $dates = [];
        $t = strtotime($from);
        while ((int) date('N', $t) !== $dow) {
            $t = strtotime('+1 day', $t);
        }
        for (; $t <= strtotime($to); $t = strtotime('+7 days', $t)) {
            $d = date('Y-m-d', $t);
            if (!function_exists('class_closed') || !class_closed($d)) {
                $dates[] = $d;
            }
        }
        if ($dates) {
            return $cache[$key] = pl_by_dates($dates);
        }
    }
    return $cache[$key] = pl_by_days($from, $to);
}

/** Cost of putting one badge on (setting pl_badge_cost, £2.50 unless changed). */
function pl_badge_cost(): float
{
    $v = trim((string) setting('pl_badge_cost', ''));
    return $v === '' || !is_numeric($v) ? 2.50 : (float) $v;
}

/** What one kit item costs us: the junior cost for kids' sizes (Y…), else the adult cost, plus its badges. Null if not set. */
function pl_kit_cost(array $p, string $size, float $badge): ?float
{
    $youth = strncmp($size, 'Y', 1) === 0;
    $base = $youth && $p['cost_youth'] !== null ? $p['cost_youth'] : ($p['cost_price'] ?? ($p['cost_youth'] ?? null));
    if ($base === null) {
        return null;
    }
    return round((float) $base + (int) ($p['badges'] ?? 0) * $badge, 2);
}

/** A cost added by hand, shared across months. */
function pl_cost_weights(array $c, string $lastMonth): array
{
    if ($c['kind'] === 'spread' && $c['to_date']) {
        return pl_by_days((string) $c['from_date'], (string) $c['to_date']);
    }
    if ($c['kind'] === 'monthly') {
        $end = $c['to_date'] ? substr((string) $c['to_date'], 0, 7) : $lastMonth;
        return array_fill_keys(pl_months(substr((string) $c['from_date'], 0, 7), $end), 1.0); // the full amount each month
    }
    return [substr((string) $c['from_date'], 0, 7) => 1.0];
}

function pl_try(callable $f, $default = [])
{
    try {
        return $f();
    } catch (Throwable $e) {
        if (!str_contains($e->getMessage(), '1146')) { // a table this Ops doesn't have yet (e.g. no Masterclass): nothing to count
            error_log('profit and loss: ' . $e->getMessage());
        }
        return $default;
    }
}

/**
 * Everything for months $months (list of 'Y-m'): lines of income and costs, each with an amount per month.
 * Line: ['key', 'label', 'area', 'type' => income|cost, 'm' => [month => amount], 'note'].
 */
function pl_data(array $months): array
{
    pl_tables();
    $from = $months[0] . '-01';
    $to = date('Y-m-t', strtotime(end($months) . '-01'));
    $in = array_flip($months);
    $lines = [];
    $add = function (string $key, string $label, string $area, string $type, string $month, float $amount, string $note = '') use (&$lines, $in) {
        if (!isset($in[$month]) || abs($amount) < 0.0001) {
            return;
        }
        $lines[$key] ??= ['key' => $key, 'label' => $label, 'area' => $area, 'type' => $type, 'm' => [], 'note' => $note];
        $lines[$key]['m'][$month] = ($lines[$key]['m'][$month] ?? 0) + $amount;
    };
    $owing = [];
    $checks = [];

    /* ---- Classes: class invoices spread over the term ---- */
    $kitInv = pl_try(fn () => array_flip(array_map('intval', array_merge(
        array_column(Db::all('SELECT DISTINCT invoice_id FROM kit_orders WHERE invoice_id IS NOT NULL'), 'invoice_id'),
        array_column(Db::all('SELECT DISTINCT invoice_id FROM shop_orders WHERE invoice_id IS NOT NULL'), 'invoice_id')))));
    $o2oInv = pl_try(fn () => array_flip(array_map('intval', array_column(Db::all('SELECT DISTINCT invoice_id FROM one2one_sessions WHERE invoice_id IS NOT NULL'), 'invoice_id'))));
    $rows = Db::all(
        "SELECT p.id, p.name, p.type, p.starts_on, p.ends_on, p.day_of_week, COUNT(*) n, SUM(i.total) total, SUM(GREATEST(i.total - i.paid_amount, 0)) owing, MIN(i.issued_on) issued
         FROM invoices i JOIN programmes p ON p.id = i.programme_id
         WHERE i.status <> 'void' AND COALESCE(p.ends_on, '2099-12-31') >= ? AND COALESCE(p.starts_on, '1900-01-01') <= ?
         GROUP BY p.id, p.name, p.type, p.starts_on, p.ends_on, p.day_of_week",
        [$from, $to]
    );
    foreach ($rows as $p) {
        $area = $p['type'] === 'class' ? 'classes' : ($p['type'] === 'camp' ? 'camps' : 'other');
        $label = $area === 'classes' ? 'Class fees (spread over each term)' : ($area === 'camps' ? 'Camp invoices' : 'Other invoices');
        foreach (pl_class_weights($p, $p['issued']) as $m => $w) {
            $add('inc_' . $area . ($area === 'classes' ? '' : '_inv'), $label, $area, 'income', $m, (float) $p['total'] * $w);
            if ($area === 'classes' && isset($in[$m])) {
                $owing[$m] = ($owing[$m] ?? 0) + (float) $p['owing'] * $w;
            }
        }
    }
    // Invoices with no class: term fees from 6B (term in the description), else other income on the invoice date
    foreach (Db::all(
        "SELECT i.id, i.total, i.paid_amount, COALESCE(i.issued_on, DATE(i.created_at)) d, COALESCE(i.description, '') description,
                (SELECT GROUP_CONCAT(l.description SEPARATOR ' ') FROM invoice_lines l WHERE l.invoice_id = i.id) lines_text
         FROM invoices i WHERE i.status <> 'void' AND i.programme_id IS NULL AND COALESCE(i.issued_on, DATE(i.created_at)) BETWEEN ? - INTERVAL 7 MONTH AND ?",
        [$from, $to]
    ) as $i) {
        if (isset($kitInv[(int) $i['id']]) || isset($o2oInv[(int) $i['id']])) {
            continue; // counted from the kit orders and 1-1 sessions themselves
        }
        $text = $i['description'] . ' ' . $i['lines_text'];
        $term = pl_term_in($text);
        if ($term && !preg_match('/\bcamp\b/i', $text)) {
            foreach (pl_by_days($term[0], $term[1]) as $m => $w) {
                $add('inc_classes', 'Class fees (spread over each term)', 'classes', 'income', $m, (float) $i['total'] * $w);
                if (isset($in[$m])) {
                    $owing[$m] = ($owing[$m] ?? 0) + max(0, (float) $i['total'] - (float) $i['paid_amount']) * $w;
                }
            }
        } elseif ((string) $i['d'] >= $from) {
            $isCamp = (bool) preg_match('/\bcamp\b/i', $text);
            $add($isCamp ? 'inc_camps_inv' : 'inc_other_inv', $isCamp ? 'Camp invoices' : 'Other invoices', $isCamp ? 'camps' : 'other', 'income', substr((string) $i['d'], 0, 7), (float) $i['total']);
        }
    }

    /* ---- Camps: paid bookings on the camp day ---- */
    foreach (pl_try(fn () => Db::all("SELECT DATE_FORMAT(day, '%Y-%m') m, SUM(paid) t, COUNT(*) n FROM camp_bookings WHERE cancelled = 0 AND day BETWEEN ? AND ? GROUP BY m", [$from, $to])) as $r) {
        $add('inc_camps', 'Camp days paid', 'camps', 'income', $r['m'], (float) $r['t']);
    }

    /* ---- 1-1s: booked sessions, and their coach pay ---- */
    foreach (pl_try(fn () => Db::all("SELECT DATE_FORMAT(session_date, '%Y-%m') m, SUM(price) t FROM one2one_sessions WHERE status = 'booked' AND session_date BETWEEN ? AND ? GROUP BY m", [$from, $to])) as $r) {
        $add('inc_one2one', '1-1 sessions', 'one2one', 'income', $r['m'], (float) $r['t']);
    }

    /* ---- Kit: shop orders and staff orders, and the cost price of every item ---- */
    foreach (pl_try(fn () => Db::all("SELECT DATE_FORMAT(paid_at, '%Y-%m') m, SUM(total) t FROM shop_orders WHERE paid_at BETWEEN ? AND ? GROUP BY m", [$from, $to . ' 23:59:59'])) as $r) {
        $add('inc_kit_shop', 'Kit: online shop', 'kit', 'income', $r['m'], (float) $r['t']);
    }
    foreach (pl_try(fn () => Db::all("SELECT DATE_FORMAT(created_at, '%Y-%m') m, SUM(quantity * COALESCE(price, 0)) t FROM kit_orders
                                      WHERE status <> 'cancelled' AND COALESCE(source, '') <> 'shop' AND created_at BETWEEN ? AND ? GROUP BY m", [$from, $to . ' 23:59:59'])) as $r) {
        $add('inc_kit_staff', 'Kit: ordered through the office', 'kit', 'income', $r['m'], (float) $r['t']);
    }
    $noCost = 0;
    $badge = pl_badge_cost();
    foreach (pl_try(fn () => Db::all("SELECT DATE_FORMAT(o.created_at, '%Y-%m') m, o.quantity, o.size, p.cost_price, p.cost_youth, p.badges
                                      FROM kit_orders o JOIN products p ON p.id = o.product_id
                                      WHERE o.status <> 'cancelled' AND o.created_at BETWEEN ? AND ?", [$from, $to . ' 23:59:59'])) as $r) {
        $each = pl_kit_cost($r, (string) $r['size'], $badge);
        if ($each === null) {
            $noCost += (int) $r['quantity'];
            continue;
        }
        $add('cost_kit', 'Kit at cost (incl. badges)', 'kit', 'cost', $r['m'], (int) $r['quantity'] * $each);
    }
    if ($noCost) {
        $checks[] = "$noCost kit item" . ($noCost === 1 ? '' : 's') . ' sold in these months ' . ($noCost === 1 ? 'has' : 'have') . ' no cost price yet, so ' . ($noCost === 1 ? 'it counts' : 'they count') . ' as free. Set cost prices below.';
    }

    /* ---- Mega Cards ---- */
    $megaCost = setting('pl_mega_cost', '');
    foreach (pl_try(fn () => Db::all("SELECT DATE_FORMAT(paid_at, '%Y-%m') m, SUM(total_pence) p, SUM(card_count) cards FROM mega_card_orders
                                      WHERE status IN ('paid', 'printed', 'collected') AND paid_at BETWEEN ? AND ? GROUP BY m", [$from, $to . ' 23:59:59'])) as $r) {
        $add('inc_mega', 'Mega Cards', 'mega', 'income', $r['m'], (int) $r['p'] / 100);
        if ($megaCost !== '') {
            $add('cost_mega', 'Mega Cards printed', 'mega', 'cost', $r['m'], (int) $r['cards'] * (float) $megaCost);
        } elseif ((int) $r['cards'] > 0) {
            $checks['mega'] = 'Mega Cards were sold but there\'s no print cost per card yet. Set it below.';
        }
    }

    /* ---- Masterclass ---- */
    foreach (pl_try(fn () => Db::all("SELECT DATE_FORMAT(created_at, '%Y-%m') m, SUM(amount) t FROM mc_payments WHERE status <> 'ignored' AND created_at BETWEEN ? AND ? GROUP BY m", [$from, $to . ' 23:59:59'])) as $r) {
        $add('inc_masterclass', 'Masterclass places', 'masterclass', 'income', $r['m'], (float) $r['t']);
    }

    /* ---- Coach pay ---- */
    $wStart = function_exists('wages_start') ? wages_start() : '2026-11-02';
    $missingRates = 0;
    foreach (pl_try(fn () => Db::all("SELECT DATE_FORMAT(shift_date, '%Y-%m') m, SUM(rate) t, SUM(rate IS NULL) missing FROM rota_shifts
                                      WHERE status = 'planned' AND shift_date BETWEEN ? AND ? GROUP BY m", [max($from, $wStart), $to])) as $r) {
        $add('cost_rota', 'Coach pay: class rota', 'classes', 'cost', $r['m'], (float) $r['t']);
        $missingRates += (int) $r['missing'];
    }
    if ($missingRates) {
        $checks[] = "$missingRates class rota session" . ($missingRates === 1 ? ' has' : 's have') . ' no pay rate set, so ' . ($missingRates === 1 ? 'it counts' : 'they count') . ' as £0 (Staff → the coach → rates).';
    }
    if ($from < $wStart) {
        $checks[] = 'Class coach pay is counted from ' . fdate($wStart, 'j M Y') . ', when the rota moved into Ops.';
    }
    $extraLabels = ['camp' => ['Coach pay: camps', 'camps'], 'one_to_one' => ['Coach pay: 1-1s', 'one2one'], 'bonus' => ['Bonuses', 'running'],
        'admin_day' => ['Admin days', 'running'], 'other' => ['Other staff payments', 'running']];
    foreach (pl_try(fn () => Db::all("SELECT kind, DATE_FORMAT(paid_for, '%Y-%m') m, SUM(amount) t FROM staff_extras WHERE paid_for BETWEEN ? AND ? GROUP BY kind, m", [$from, $to])) as $r) {
        [$label, $area] = $extraLabels[$r['kind']] ?? $extraLabels['other'];
        $add('cost_extra_' . (isset($extraLabels[$r['kind']]) ? $r['kind'] : 'other'), $label, $area, 'cost', $r['m'], (float) $r['t']);
    }

    /* ---- Card fees (Stripe) ---- */
    foreach (pl_try(fn () => Db::all("SELECT DATE_FORMAT(created_at, '%Y-%m') m, SUM(fee) t FROM stripe_txn WHERE created_at BETWEEN ? AND ? GROUP BY m", [$from, $to . ' 23:59:59'])) as $r) {
        $add('cost_stripe', 'Card fees (Stripe)', 'running', 'cost', $r['m'], (float) $r['t']);
    }

    /* ---- Costs added by hand ---- */
    $costs = Db::all('SELECT * FROM pl_costs WHERE deleted_at IS NULL AND from_date <= ? AND (to_date IS NULL OR to_date >= ? OR kind = \'once\') ORDER BY from_date, id', [$to, $from]);
    foreach ($costs as $c) {
        $area = isset(PL_AREAS[$c['area']]) ? $c['area'] : 'running';
        foreach (pl_cost_weights($c, end($months)) as $m => $w) {
            $add('cost_hand_' . $area . '_' . md5(mb_strtolower(trim((string) $c['label']))), (string) $c['label'], $area, 'cost', $m, (float) $c['amount'] * $w, 'added');
        }
    }

    // Totals
    $tot = ['income' => [], 'cost' => []];
    $area = [];
    foreach ($lines as $l) {
        foreach ($l['m'] as $m => $v) {
            $tot[$l['type']][$m] = ($tot[$l['type']][$m] ?? 0) + $v;
            $area[$l['area']][$m] = ($area[$l['area']][$m] ?? 0) + ($l['type'] === 'income' ? $v : -$v);
        }
    }
    $order = fn ($l) => [array_search($l['area'], array_keys(PL_AREAS), true), $l['note'] === 'added' ? 1 : 0, $l['label']];
    $inc = array_values(array_filter($lines, fn ($l) => $l['type'] === 'income'));
    $cst = array_values(array_filter($lines, fn ($l) => $l['type'] === 'cost'));
    usort($inc, fn ($a, $b) => $order($a) <=> $order($b));
    usort($cst, fn ($a, $b) => $order($a) <=> $order($b));
    return ['months' => $months, 'income' => $inc, 'costs' => $cst, 'tot' => $tot, 'area' => $area, 'owing' => $owing, 'checks' => array_values($checks)];
}

/** Months to show: ?from=Y-m&to=Y-m, else the last 6 months to next month, never before pl_start. */
function pl_range(): array
{
    $ok = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}$/', $v);
    $to = $ok(input('to')) ? (string) input('to') : date('Y-m', strtotime('first day of next month'));
    $from = $ok(input('from')) ? (string) input('from') : date('Y-m', strtotime("$to-01 -6 months"));
    $from = max($from, pl_start());
    if ($from > $to) {
        $from = $to;
    }
    $months = pl_months($from, $to);
    return array_slice($months, -24);
}

/* ---------------------------------------------------------------- pages */

/** GET /reports/pl */
function report_pl(): void
{
    pl_require();
    $months = pl_range();
    $d = pl_data($months);
    render('reports/pl', ['title' => 'Profit and loss', 'd' => $d,
        'costList' => Db::all('SELECT c.*, u.name AS who FROM pl_costs c LEFT JOIN users u ON u.id = c.user_id WHERE c.deleted_at IS NULL ORDER BY c.from_date DESC, c.id DESC LIMIT 300'),
        'products' => pl_try(fn () => Db::all('SELECT id, name, price, youth_price, cost_price, cost_youth, badges, active, is_bundle FROM products WHERE is_bundle = 0 ORDER BY active DESC, sort_order, id')),
        'badgeCost' => pl_badge_cost(),
        'megaCost' => setting('pl_mega_cost', ''), 'megaPrice' => pl_try(fn () => (int) Db::value("SELECT setting_value FROM mega_card_settings WHERE setting_key = 'price_pence'") ?: 2500, 2500)]);
}

/** GET /reports/pl/csv */
function report_pl_csv(): void
{
    pl_require();
    $d = pl_data(pl_range());
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="profit-and-loss-' . $d['months'][0] . '-to-' . end($d['months']) . '.csv"');
    $out = fopen('php://output', 'w');
    $head = array_map(fn ($m) => date('M Y', strtotime("$m-01")), $d['months']);
    fputcsv($out, array_merge(['', 'Area'], $head, ['Total']));
    $row = function (string $label, string $area, array $vals) use ($out, $d) {
        $cells = array_map(fn ($m) => number_format((float) ($vals[$m] ?? 0), 2, '.', ''), $d['months']);
        fputcsv($out, array_merge([$label, $area], $cells, [number_format(array_sum(array_map(fn ($m) => (float) ($vals[$m] ?? 0), $d['months'])), 2, '.', '')]));
    };
    fputcsv($out, ['INCOME']);
    foreach ($d['income'] as $l) {
        $row($l['label'], PL_AREAS[$l['area']], $l['m']);
    }
    $row('Total income', '', $d['tot']['income']);
    fputcsv($out, ['COSTS']);
    foreach ($d['costs'] as $l) {
        $row($l['label'], PL_AREAS[$l['area']], $l['m']);
    }
    $row('Total costs', '', $d['tot']['cost']);
    $profit = [];
    foreach ($d['months'] as $m) {
        $profit[$m] = ($d['tot']['income'][$m] ?? 0) - ($d['tot']['cost'][$m] ?? 0);
    }
    $row('Profit', '', $profit);
    fputcsv($out, ['PROFIT BY AREA']);
    foreach (PL_AREAS as $k => $name) {
        if (isset($d['area'][$k])) {
            $row($name, '', $d['area'][$k]);
        }
    }
    fclose($out);
}

/** POST /reports/pl/cost: add a cost. */
function report_pl_cost_add(): void
{
    pl_require();
    pl_tables();
    $back = '/reports/pl?' . http_build_query(array_filter(['from' => input('from_m'), 'to' => input('to_m')])) . '#costs';
    $label = mb_substr(trim((string) input('label', '')), 0, 120);
    $amount = round((float) str_replace([',', '£'], '', (string) input('amount', '0')), 2);
    $kind = isset(PL_COST_KINDS[(string) input('kind')]) ? (string) input('kind') : 'once';
    $area = isset(PL_AREAS[(string) input('area')]) ? (string) input('area') : 'running';
    $fromD = (string) input($kind === 'once' ? 'on' : ($kind === 'spread' ? 'from' : 'month_from'), '');
    $toD = (string) input($kind === 'spread' ? 'to' : 'month_to', '');
    if ($kind === 'monthly') {
        $fromD = preg_match('/^\d{4}-\d{2}$/', $fromD) ? $fromD . '-01' : '';
        $toD = preg_match('/^\d{4}-\d{2}$/', $toD) ? date('Y-m-t', strtotime($toD . '-01')) : '';
    }
    $valid = fn ($v) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v);
    if ($label === '' || $amount <= 0 || !$valid($fromD) || ($kind === 'spread' && (!$valid($toD) || $toD < $fromD)) || ($kind === 'monthly' && $toD !== '' && $toD < $fromD)) {
        flash($kind === 'spread' ? 'Give it a name, an amount and the dates it covers (the end on or after the start).' : 'Give it a name, an amount and a date.', 'bad');
        redirect($back);
    }
    $id = Db::insert('pl_costs', ['area' => $area, 'label' => $label, 'amount' => $amount, 'kind' => $kind, 'from_date' => $fromD,
        'to_date' => $kind === 'once' || $toD === '' ? null : $toD, 'note' => mb_substr(trim((string) input('note', '')), 0, 255) ?: null, 'user_id' => Auth::id()]);
    audit('pl_cost_added', null, $id, ['area' => $area, 'kind' => $kind]);
    flash('Added: ' . $label . ', ' . money($amount) . ($kind === 'monthly' ? ' a month' : '') . '.');
    redirect($back);
}

/** POST /reports/pl/cost/{id}/delete */
function report_pl_cost_delete(int $id): void
{
    pl_require();
    pl_tables();
    Db::run('UPDATE pl_costs SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL', [$id]);
    audit('pl_cost_deleted', null, $id);
    flash('Cost removed.');
    redirect('/reports/pl#costs');
}

/** POST /reports/pl/prices: Mega Card print cost and kit cost prices. */
function report_pl_prices(): void
{
    pl_require();
    pl_tables();
    $num = function ($v): ?float {
        $v = trim(str_replace([',', '£'], '', (string) $v));
        return $v === '' || !is_numeric($v) || (float) $v < 0 ? null : round((float) $v, 2);
    };
    $mc = $num(input('mega_cost', ''));
    bk_set('pl_mega_cost', $mc === null ? '' : (string) $mc);
    $bc = $num(input('badge_cost', ''));
    bk_set('pl_badge_cost', $bc === null ? '' : (string) $bc);
    $n = 0;
    $youth = (array) ($_POST['cost_youth'] ?? []);
    $badges = (array) ($_POST['badges'] ?? []);
    foreach ((array) ($_POST['cost'] ?? []) as $pid => $v) {
        $pid = (int) $pid;
        if ($pid > 0) {
            $b = trim((string) ($badges[$pid] ?? ''));
            Db::run('UPDATE products SET cost_price = ?, cost_youth = ?, badges = ? WHERE id = ? AND is_bundle = 0',
                [$num($v), $num($youth[$pid] ?? ''), $b === '' || !ctype_digit($b) ? null : min(9, (int) $b), $pid]);
            $n++;
        }
    }
    audit('pl_prices_saved', null, null, ['kit_items' => $n]);
    flash('Cost prices saved.');
    redirect('/reports/pl#prices');
}

/** For the nightly check: only whether the right people have access and what's missing. No money. */
function pl_health(): array
{
    pl_tables();
    $ids = array_map('intval', array_filter(array_map('trim', explode(',', (string) setting('pl_user_ids', '1,5')))));
    $names = [];
    foreach ($ids as $id) {
        $n = (string) Db::value('SELECT name FROM users WHERE id = ? AND active = 1', [$id]);
        $names[] = preg_match('/^(ben|matt)/i', $n) ? strtolower(strtok($n, ' ')) : 'someone else';
    }
    return ['who' => $names, 'costs' => (int) Db::value('SELECT COUNT(*) FROM pl_costs WHERE deleted_at IS NULL'),
        'kit_no_cost' => (int) Db::value('SELECT COUNT(*) FROM products WHERE is_bundle = 0 AND active = 1 AND cost_price IS NULL AND cost_youth IS NULL'),
        'mega_cost' => setting('pl_mega_cost', '') !== ''];
}
