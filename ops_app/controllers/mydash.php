<?php
declare(strict_types=1);

/*
 * Staff dashboards: each person lands on their own dashboard, made of panels they can switch on and off.
 * Presets give a sensible starting set per job (accounts, sales, overview); "full" is the original dashboard.
 */

const DASH_PRESETS = [
    'accounts' => 'Accounts & retention (lapses, unpaid, failed DDs)',
    'sales' => 'Sales (enquiries, hot leads, trialists)',
    'overview' => 'Overview (money, members, sales, wages)',
    'full' => 'The full dashboard (everything, as before)',
];

/** Panels a day-to-day login (Auth::isDaily) can have: their own work, no overviews or money. */
const DASH_DAILY_PANELS = ['today', 'my_tasks', 'my_sales', 'new_enquiries', 'hot_leads', 'trialists', 'links_waiting', 'todays_classes', 'registers', 'birthdays', 'kit', 'boards'];

/** Every panel: [title, group, which presets switch it on by default]. */
const DASH_PANELS = [
    'today' => ['What I\'ve done today', 'Everyone', ['accounts', 'sales', 'overview']],
    'team_today' => ['Team today', 'Overview', ['overview']],
    'my_tasks' => ['My tasks', 'Everyone', ['accounts', 'sales', 'overview']],
    'unpaid' => ['Unpaid invoices to chase', 'Accounts', ['accounts']],
    'dd_failed' => ['Failed Direct Debits', 'Accounts', ['accounts']],
    'not_renewing' => ['Not coming back next term', 'Accounts', ['accounts']],
    'lapsed' => ['Recently lapsed', 'Accounts', ['accounts']],
    'card_schedules' => ['Card schedules', 'Accounts', ['accounts']],
    'swaps' => ['Class swap requests', 'Accounts', ['accounts']],
    'credits' => ['Accounts in credit', 'Accounts', ['accounts']],
    'at_risk' => ['Families at risk', 'Accounts', ['accounts', 'overview']],
    'lead_speed' => ['Speed to lead', 'Sales', ['sales', 'overview']],
    'forecast' => ['Next term forecast', 'Overview', ['overview']],
    'my_sales' => ['My sales this week', 'Sales', ['sales']],
    'new_enquiries' => ['New enquiries', 'Sales', ['sales']],
    'hot_leads' => ['Hot leads', 'Sales', ['sales']],
    'trialists' => ['Trialists to activate', 'Sales', ['sales']],
    'links_waiting' => ['Payment links waiting', 'Sales', ['sales']],
    'money' => ['Money', 'Overview', ['overview']],
    'members' => ['Members & classes', 'Overview', ['overview']],
    'sales_overview' => ['Sales team', 'Overview', ['overview']],
    'wages' => ['Wage bill', 'Overview', ['overview']],
    'boards' => ['Task boards', 'Everyone', ['overview']],
    'todays_classes' => ['Today\'s classes', 'Everyone', ['sales']],
    'absences' => ['Missing sessions', 'Everyone', ['accounts']],
    'registers' => ['Registers to chase', 'Everyone', ['accounts', 'sales', 'overview']],
    'birthdays' => ['Birthdays coming up', 'Everyone', []],
    'kit' => ['Kit to collect', 'Everyone', []],
    'coach_requests' => ['Coach requests waiting', 'Everyone', ['accounts', 'overview']], // controllers/coachbadges.php
];

/** Whose dashboard is being built: normally the logged-in person, or someone Ben is looking at. */
function dash_user(?array $set = null): array
{
    static $user = null;
    if ($set !== null) {
        $user = $set;
    }
    return $user ?? (Auth::user() ?? []);
}

/** Ben (anyone with full finance access) can open any member of staff's dashboard. */
function dash_can_view_others(): bool
{
    return Auth::canSeeFinance();
}

/** [preset, enabled panel keys] for the person whose dashboard it is. */
function dash_settings(): array
{
    $u = Db::one('SELECT dash_preset, dash_panels FROM users WHERE id = ?', [(int) (dash_user()['id'] ?? 0)]) ?? [];
    $preset = isset(DASH_PRESETS[$u['dash_preset'] ?? '']) ? $u['dash_preset'] : 'full';
    $panels = json_decode((string) ($u['dash_panels'] ?? ''), true);
    if (!is_array($panels)) {
        $panels = dash_preset_panels($preset);
    }
    $panels = array_values(array_filter($panels, fn($k) => isset(DASH_PANELS[$k])));
    if (!Auth::canSeeFinance()) {
        $panels = array_values(array_diff($panels, ['money', 'forecast']));
    }
    if (!Auth::canSeeStaffPay()) {
        $panels = array_values(array_diff($panels, ['wages']));
    }
    if (Auth::isDaily()) {
        // 23 Dec 2026: day-to-day logins get their own work, not the bigger picture
        $panels = array_values(array_intersect($panels, DASH_DAILY_PANELS));
        if (!$panels) {
            $panels = DASH_DAILY_PANELS;
        }
    }
    return [$preset, $panels];
}

function dash_preset_panels(string $preset): array
{
    return array_keys(array_filter(DASH_PANELS, fn($p) => in_array($preset, $p[2], true)));
}

/** GET / — your own dashboard, or the full one. */
function dashboard(): void
{
    Auth::require();
    if (function_exists('dash_past_day') && ($pd = dash_past_day()) !== null) {
        dash_past((int) Auth::id(), $pd);
        return;
    }
    [$preset, $panels] = dash_settings();
    if ($preset === 'full') {
        dashboard_full();
        return;
    }
    membership_daily_check();
    $panelData = [];
    foreach ($panels as $k) {
        $fn = 'dash_panel_' . $k;
        $panelData[$k] = function_exists($fn) ? $fn() : [];
    }
    $staffList = dash_can_view_others() ? Db::all('SELECT id, name, dash_preset FROM users WHERE active = 1 ORDER BY name') : [];
    $viewing = null;
    render('mydash/index', compact('preset', 'panels', 'panelData', 'staffList', 'viewing') + ['title' => 'My dashboard']);
}

/** GET /dashboard/staff/{id} — Ben looking at someone else's dashboard, exactly as they see it. */
function dashboard_staff(int $id): void
{
    Auth::require();
    if (!dash_can_view_others()) {
        http_response_code(403);
        exit('Only people with full finance access can see other dashboards.');
    }
    $viewing = Db::one('SELECT id, name, email, role, finance_access FROM users WHERE id = ? AND active = 1', [$id]) ?? not_found();
    if ((int) $viewing['id'] === Auth::id()) {
        redirect('/');
    }
    if (function_exists('dash_past_day') && ($pd = dash_past_day()) !== null) {
        dash_past((int) $viewing['id'], $pd);
        return;
    }
    dash_user($viewing);
    [$preset, $panels] = dash_settings();
    if ($preset === 'full') {
        $panels = ['today', 'my_tasks'];
    }
    $panelData = [];
    foreach ($panels as $k) {
        $fn = 'dash_panel_' . $k;
        $panelData[$k] = function_exists($fn) ? $fn() : [];
    }
    $staffList = Db::all('SELECT id, name, dash_preset FROM users WHERE active = 1 ORDER BY name');
    render('mydash/index', compact('preset', 'panels', 'panelData', 'staffList', 'viewing') + ['title' => $viewing['name'] . '\'s dashboard']);
}

/** GET /overview — the full dashboard, whatever your own is set to. */
function dashboard_overview(): void
{
    Auth::require();
    dashboard_full();
}

/** GET /dashboard/customise */
function dashboard_customise(): void
{
    Auth::require();
    [$preset, $panels] = dash_settings();
    render('mydash/customise', compact('preset', 'panels') + ['title' => 'Customise my dashboard']);
}

/** POST /dashboard/customise */
function dashboard_customise_save(): void
{
    Auth::require();
    $preset = (string) input('preset', 'full');
    $preset = isset(DASH_PRESETS[$preset]) ? $preset : 'full';
    [$oldPreset] = dash_settings();
    if (input('reset') === '1' || $preset !== $oldPreset) {
        $panels = null; // a new job (or "standard panels") starts from that job's usual panels
    } else {
        $chosen = $_POST['panels'] ?? [];
        $panels = array_values(array_filter(array_keys(DASH_PANELS), fn($k) => is_array($chosen) && in_array($k, $chosen, true)));
    }
    Db::run('UPDATE users SET dash_preset = ?, dash_panels = ? WHERE id = ?', [$preset, $panels === null ? null : json_encode($panels), Auth::id()]);
    flash($preset === 'full' ? 'You\'ll see the full dashboard.' : 'Dashboard saved.');
    redirect('/');
}

/** POST /dashboard/hide — the "Hide" button on a panel. */
function dashboard_hide_panel(): void
{
    Auth::require();
    $key = (string) input('panel', '');
    [$preset, $panels] = dash_settings();
    $panels = array_values(array_diff($panels, [$key]));
    Db::run('UPDATE users SET dash_panels = ? WHERE id = ?', [json_encode($panels), Auth::id()]);
    flash((DASH_PANELS[$key][0] ?? 'Panel') . ' hidden. Switch it back on under Customise.');
    redirect('/');
}

/** The salesperson name (from Sales) that matches the logged-in person, if any. */
function dash_my_seller(): ?string
{
    $me = (string) (dash_user()['name'] ?? '');
    foreach (sales_people() as $p) {
        if ($me !== '' && stripos($me, $p) === 0) {
            return $p;
        }
    }
    return null;
}

/** The number shown next to a panel's title (null = no count for that panel). */
function dash_panel_count(string $key, array $d): ?int
{
    return match ($key) {
        'money', 'members', 'wages', 'my_sales', 'sales_overview' => null,
        'unpaid' => (int) ($d['summary']['chase']['n'] ?? 0),
        'dd_failed' => (int) ($d['summary']['n'] ?? 0),
        'new_enquiries' => (int) ($d['total'] ?? 0),
        'card_schedules' => count($d['check'] ?? []) + count($d['soon'] ?? []),
        'today' => array_sum($d['actions'] ?? []) + (int) ($d['calls'] ?? 0) + (int) ($d['notes'] ?? 0),
        default => isset($d['total']) ? (int) $d['total'] : (isset($d['rows']) ? count($d['rows']) : null),
    };
}

/* ---------- Panel data ---------- */

/** What each audit action means, for the "done today" summaries. */
const DASH_ACTIONS = [
    'sale_logged' => 'Sales logged',
    'sale_paid' => 'Payment links marked paid',
    'payment_recorded' => 'Payments recorded',
    'bulk_payment' => 'Bulk payment runs',
    'invoice_created' => 'Invoices raised',
    'invoice_updated' => 'Invoices edited',
    'invoice_voided' => 'Invoices voided',
    'credit_applied' => 'Credits applied',
    'enrolled' => 'Children put in a class',
    'child_created' => 'Children added',
    'moved_class' => 'Class moves',
    'swap_requested' => 'Swap requests logged',
    'swap_updated' => 'Swap options sent',
    'not_renewing' => 'Marked not renewing',
    'renewing_again' => 'Saved (renewing again)',
    'left_class' => 'Removed from a class',
    'rejoined_class' => 'Put back in a class',
    'dd_failed' => 'Failed DDs recorded',
    'dd_failure_resolved' => 'Failed DDs resolved',
    'family_updated' => 'Family details updated',
    'family_dd_cancelled' => 'DDs marked cancelled',
    'tag_added' => 'Tags added',
    'task_created' => 'Tasks created',
    'task_done' => 'Tasks ticked off',
    'kit_ordered' => 'Kit orders',
    'kit_status' => 'Kit orders updated',
    'register_saved' => 'Registers taken',
    'class_created' => 'Classes created',
    'leave_added' => 'Holidays/sickness added',
    'rota.add' => 'Rota shifts added',
];

/** The figures for one person's day. */
function dash_day_summary(int $userId, string $name, string $date): array
{
    $seller = null;
    foreach (sales_people() as $p) {
        if ($name !== '' && stripos($name, $p) === 0) {
            $seller = $p;
        }
    }
    $actions = [];
    foreach (Db::all(
        "SELECT action, COUNT(*) AS n FROM audit_log WHERE user_id = ? AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY
           AND action NOT IN ('migrate','invoice_pdf','view_medical','csv_export','login') GROUP BY action",
        [$userId, $date, $date]
    ) as $r) {
        $actions[$r['action']] = (int) $r['n'];
    }
    $sales = $seller ? Db::one(
        "SELECT SUM(outcome = 'converted') AS members, SUM(outcome = 'trial') AS trials, COALESCE(SUM(paid_now + next_paid), 0) AS taken
         FROM sales WHERE seller = ? AND sale_date = ?",
        [$seller, $date]
    ) : null;
    $calls = Db::one(
        "SELECT COUNT(*) AS n, SUM(f.membership_status LIKE 'Lapsed%') AS lapsed
         FROM calls c JOIN families f ON f.id = c.family_id WHERE c.user_id = ? AND c.called_at >= ? AND c.called_at < ? + INTERVAL 1 DAY",
        [$userId, $date, $date]
    );
    return [
        'seller' => $seller,
        'actions' => $actions,
        'sales' => $sales,
        'paid_in' => (float) Db::value('SELECT COALESCE(SUM(amount), 0) FROM invoice_payments WHERE user_id = ? AND DATE(created_at) = ?', [$userId, $date]),
        'calls' => (int) ($calls['n'] ?? 0),
        'lapsed_calls' => (int) ($calls['lapsed'] ?? 0),
        'lapsed_set' => (int) Db::value(
            "SELECT COUNT(*) FROM audit_log WHERE user_id = ? AND action = 'family_updated' AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY AND details LIKE '%Lapsed%'",
            [$userId, $date, $date]
        ),
        'notes' => (int) Db::value('SELECT COUNT(*) FROM notes WHERE user_id = ? AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY', [$userId, $date, $date]),
        'swaps_done' => (int) Db::value("SELECT COUNT(*) FROM swap_requests WHERE done_by = ? AND status = 'done' AND done_at >= ? AND done_at < ? + INTERVAL 1 DAY", [$userId, $date, $date]),
        'tasks_done' => (int) Db::value('SELECT COUNT(*) FROM tasks WHERE done_by = ? AND done_at >= ? AND done_at < ? + INTERVAL 1 DAY', [$userId, $date, $date]),
        'texts' => (int) Db::value("SELECT COUNT(*) FROM notes WHERE user_id = ? AND related_type = 'family' AND body LIKE 'Text sent (%' AND created_at >= ? AND created_at < ? + INTERVAL 1 DAY", [$userId, $date, $date]),
    ];
}

/** "What I've done today": the person's own figures, plus their latest actions. */
function dash_panel_today(): array
{
    $u = dash_user();
    $day = dash_day_summary((int) ($u['id'] ?? 0), (string) ($u['name'] ?? ''), date('Y-m-d'));
    $day['places'] = (int) Db::value( // 29 Dec 2026: real classes only, so the Paid Lapse list isn't counted as members
        "SELECT COUNT(*) FROM enrolments e JOIN programmes p ON p.id = e.programme_id
         WHERE e.status = 'active' AND " . real_class_sql('p')
    );
    $day['feed'] = Db::all(
        "SELECT action, entity, entity_id, created_at FROM audit_log
         WHERE user_id = ? AND created_at >= CURDATE() AND action NOT IN ('migrate','invoice_pdf','view_medical','csv_export','login')
         ORDER BY id DESC LIMIT 12",
        [(int) ($u['id'] ?? 0)]
    );
    return $day;
}

/** Ben's view: one line per member of staff for today. */
function dash_panel_team_today(): array
{
    $rows = [];
    foreach (Db::all('SELECT id, name FROM users WHERE active = 1 ORDER BY name') as $u) {
        $d = dash_day_summary((int) $u['id'], (string) $u['name'], date('Y-m-d'));
        $d['id'] = (int) $u['id'];
        $d['name'] = $u['name'];
        $d['total'] = array_sum($d['actions']) + $d['calls'];
        $rows[] = $d;
    }
    return ['rows' => $rows];
}

function dash_panel_my_tasks(): array
{
    return ['rows' => Db::all(
        'SELECT * FROM tasks WHERE done_at IS NULL AND assigned_to = ? ORDER BY due_on IS NULL, due_on LIMIT 100',
        [(int) (dash_user()['id'] ?? 0)]
    ), 'total' => (int) Db::value('SELECT COUNT(*) FROM tasks WHERE done_at IS NULL AND assigned_to = ?', [(int) (dash_user()['id'] ?? 0)])];
}

function dash_panel_boards(): array
{
    return ['rows' => Db::all(
        "SELECT board, COUNT(*) AS open_count, SUM(due_on IS NOT NULL AND due_on < CURDATE()) AS overdue
         FROM tasks WHERE done_at IS NULL GROUP BY board ORDER BY overdue DESC, open_count DESC"
    )];
}

function dash_panel_unpaid(): array
{
    $g = unpaid_group_sql();
    return [
        'summary' => unpaid_summary(),
        'rows' => Db::all(
            "SELECT i.id, i.total, i.paid_amount, i.issued_on, f.id AS family_id, f.name AS family, f.phone,
                COALESCE(p.name, i.notes) AS programme, DATEDIFF(CURDATE(), i.issued_on) AS age_days
             FROM invoices i LEFT JOIN families f ON f.id = i.family_id LEFT JOIN programmes p ON p.id = i.programme_id
             WHERE i.status IN ('not_paid','part_paid') AND i.total - i.paid_amount > 0 AND $g IN ('not_paid','no_dd')
             ORDER BY i.issued_on, i.id LIMIT 100"
        ),
    ];
}

function dash_panel_dd_failed(): array
{
    return [
        'summary' => Db::one('SELECT COUNT(*) AS n, COALESCE(SUM(owed), 0) AS owed FROM dd_failures WHERE resolved_at IS NULL'),
        'rows' => Db::all(
            'SELECT d.*, f.name AS family, f.phone FROM dd_failures d LEFT JOIN families f ON f.id = d.family_id
             WHERE d.resolved_at IS NULL ORDER BY d.failed_on, d.id LIMIT 100'
        ),
    ];
}

function dash_panel_not_renewing(): array
{
    $rows = Db::all(
        "SELECT e.id, e.not_renewing_reason, e.not_renewing_on, c.id AS child_id, c.first_name, c.last_name,
            p.id AS programme_id, p.name AS programme, p.ends_on, f.id AS family_id, f.name AS family, f.phone
         FROM enrolments e JOIN programmes p ON p.id = e.programme_id JOIN children c ON c.id = e.child_id
         LEFT JOIN families f ON f.id = c.family_id
         WHERE e.status = 'active' AND e.not_renewing = 1 AND p.archived = 0 AND p.status IN ('live','pending')
           AND (p.ends_on IS NULL OR p.ends_on >= CURDATE())
         ORDER BY e.not_renewing_on DESC, e.id DESC"
    );
    return ['count' => count($rows), 'rows' => array_slice($rows, 0, 100), 'total' => count($rows),
        'lapse' => function_exists('dash_term_lapses') ? dash_term_lapses() : null];
}

function dash_panel_lapsed(): array
{
    $since = date('Y-m-d', strtotime('-90 days'));
    $total = (int) Db::value(
        "SELECT COUNT(*) FROM (SELECT f.id, MAX(p.ends_on) AS last_class_end FROM families f JOIN enrolments e ON e.family_id = f.id
         JOIN programmes p ON p.id = e.programme_id WHERE f.membership_status LIKE 'Lapsed%' GROUP BY f.id HAVING last_class_end >= ?) x",
        [$since]
    );
    return ['since' => $since, 'total' => $total, 'rows' => Db::all(
        "SELECT f.id, f.name, f.phone, f.membership_status, MAX(p.ends_on) AS last_class_end,
            (SELECT MAX(called_at) FROM calls cl WHERE cl.family_id = f.id) AS last_call
         FROM families f JOIN enrolments e ON e.family_id = f.id JOIN programmes p ON p.id = e.programme_id
         WHERE f.membership_status LIKE 'Lapsed%'
         GROUP BY f.id HAVING last_class_end >= ?
         ORDER BY last_call IS NOT NULL, last_class_end DESC LIMIT 200",
        [$since]
    )];
}

/** The day of the month an RC tag means: "RC 1/m" → 1, "RC 28/m" → 28. */
function rc_day(?string $tags): ?int
{
    foreach (explode('||', (string) $tags) as $t) {
        if (preg_match('#^\s*RC(?![a-z]).*?(\d{1,2})\s*/\s*m#i', $t, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 31) {
            return (int) $m[1];
        }
    }
    return null;
}

/** That day in a given month, pulled back to the month's last day if it's short. */
function rc_date(int $day, string $month): string
{
    $last = (int) date('t', strtotime("$month-01"));
    return sprintf('%s-%02d', $month, min($day, $last));
}

/**
 * Recurring Card (RC) families: no live Direct Debit, they pay by card on a third-party system on a set day
 * ("RC 1/m" = 1st of the month, "RC 28/m" = 28th). Staff check the payment went through and record it here.
 */
function dash_panel_card_schedules(): array
{
    $rcTag = "EXISTS (SELECT 1 FROM taggings tg JOIN tags t ON t.id = tg.tag_id WHERE tg.related_type = 'family' AND tg.related_id = f.id AND t.name LIKE 'RC%')";
    $rows = Db::all(
        "SELECT f.id, f.name, f.phone, f.membership_status,
            (SELECT GROUP_CONCAT(t.name ORDER BY tg.source = '6b' SEPARATOR '||') FROM taggings tg JOIN tags t ON t.id = tg.tag_id
              WHERE tg.related_type = 'family' AND tg.related_id = f.id AND t.name LIKE 'RC%') AS rc_tags,
            (SELECT COALESCE(SUM(i.total - i.paid_amount), 0) FROM invoices i WHERE i.family_id = f.id AND i.status IN ('not_paid','part_paid')) AS owed,
            (SELECT i.id FROM invoices i WHERE i.family_id = f.id AND i.status IN ('not_paid','part_paid') ORDER BY i.issued_on, i.id LIMIT 1) AS invoice_id,
            GREATEST(
              COALESCE((SELECT MAX(ip.paid_on) FROM invoice_payments ip JOIN invoices i2 ON i2.id = ip.invoice_id WHERE i2.family_id = f.id), '1970-01-01'),
              COALESCE((SELECT MAX(i3.paid_on) FROM invoices i3 WHERE i3.family_id = f.id), '1970-01-01')) AS last_paid
         FROM families f
         WHERE f.membership_status LIKE '%Recurring Card%' OR $rcTag"
    );
    $today = date('Y-m-d');
    $out = ['check' => [], 'soon' => [], 'no_day' => 0, 'paid_up' => 0, 'total' => 0];
    foreach ($rows as $r) {
        if ($r['rc_tags'] === null && stripos((string) $r['membership_status'], 'recurring card') === false) {
            continue;
        }
        $out['total']++;
        if ((float) $r['owed'] <= 0.004) {
            $out['paid_up']++;
            continue;
        }
        $day = rc_day($r['rc_tags']);
        if ($day === null) {
            $out['no_day']++;
            $r['due'] = null;
            $out['check'][] = $r + ['state' => 'no_day'];
            continue;
        }
        $thisMonth = rc_date($day, date('Y-m'));
        $due = $thisMonth <= $today ? $thisMonth : rc_date($day, date('Y-m', strtotime(date('Y-m-01') . ' -1 month')));
        $next = $thisMonth > $today ? $thisMonth : rc_date($day, date('Y-m', strtotime(date('Y-m-01') . ' +1 month')));
        $r['day'] = $day;
        if (substr((string) $r['last_paid'], 0, 10) < $due) {
            $out['check'][] = $r + ['state' => 'check', 'due' => $due];
        } elseif ($next <= date('Y-m-d', strtotime('+7 days'))) {
            $out['soon'][] = $r + ['state' => 'soon', 'due' => $next];
        }
    }
    usort($out['check'], fn($a, $b) => strcmp((string) $a['due'], (string) $b['due']));
    usort($out['soon'], fn($a, $b) => strcmp($a['due'], $b['due']));
    return $out;
}

/** Families with credit on their account right now (12 Nov 2026): who and how much, plus anything they still owe. */
function dash_panel_credits(): array
{
    $rows = Db::all(
        "SELECT f.id AS family_id, f.name AS family, f.legacy_id, f.phone, SUM(fc.amount) AS balance, MAX(fc.created_at) AS last_change,
            (SELECT COALESCE(SUM(i.total - i.paid_amount), 0) FROM invoices i WHERE i.family_id = f.id AND i.status IN ('not_paid','part_paid')) AS owes
         FROM family_credits fc JOIN families f ON f.id = fc.family_id
         GROUP BY f.id, f.name, f.legacy_id, f.phone HAVING balance > 0.004 ORDER BY balance DESC, f.name"
    );
    $holding = 0;
    if (function_exists('holding_credit_classes')) {
        foreach (holding_credit_classes() as $p) {
            $holding += (int) Db::value(
                "SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = ? AND e.status = 'active'
                   AND NOT EXISTS (SELECT 1 FROM family_credits fc WHERE fc.enrolment_id = e.id)
                   AND (SELECT COALESCE(SUM(i.paid_amount), 0) FROM invoices i WHERE i.programme_id = e.programme_id AND i.family_id = e.family_id
                        AND i.status <> 'void' AND (i.enrolment_id = e.id OR i.enrolment_id IS NULL)) > 0",
                [$p['id']]
            );
        }
    }
    return ['rows' => $rows, 'sum' => array_sum(array_column($rows, 'balance')), 'holding' => $holding];
}

function dash_panel_swaps(): array
{
    return ['rows' => Db::all(
        "SELECT s.id, s.status, s.wanted, s.received_on, s.child_id, c.first_name, c.last_name, p.name AS from_class
         FROM swap_requests s JOIN children c ON c.id = s.child_id LEFT JOIN programmes p ON p.id = s.from_programme_id
         WHERE s.status IN ('new','offered') ORDER BY s.status = 'offered', s.received_on, s.id LIMIT 100"
    )];
}

/**
 * 1-1s booked per salesperson since a date (12 Nov 2026): a separate tally, not part of the class sales figures.
 * Counted when the 1-1 was booked (not the session date); cancelled ones don't count. Keyed by Sales name where it matches.
 */
function dash_o2o_by_seller(string $from, ?string $to = null): array
{
    $out = [];
    try {
        if (!Db::one("SHOW TABLES LIKE 'one2one_sessions'")) {
            return $out;
        }
        $rows = Db::all("SELECT o.created_by, u.name, COUNT(*) AS n, COALESCE(SUM(o.price), 0) AS value
            FROM one2one_sessions o LEFT JOIN users u ON u.id = o.created_by
            WHERE o.status <> 'cancelled' AND o.created_at >= ?" . ($to ? ' AND o.created_at < ?' : '') . "
            GROUP BY o.created_by, u.name", $to ? [$from, $to] : [$from]);
    } catch (Throwable) {
        return $out;
    }
    $people = function_exists('sales_people') ? sales_people() : [];
    foreach ($rows as $r) {
        $name = (string) ($r['name'] ?? '');
        $who = $name !== '' ? $name : 'Unknown';
        foreach ($people as $p) {
            if ($name !== '' && stripos($name, $p) === 0) {
                $who = $p;
                break;
            }
        }
        $out[$who]['n'] = ($out[$who]['n'] ?? 0) + (int) $r['n'];
        $out[$who]['value'] = ($out[$who]['value'] ?? 0) + (float) $r['value'];
    }
    return $out;
}

function dash_panel_my_sales(): array
{
    $week = sales_monday(date('Y-m-d'));
    $seller = dash_my_seller();
    $by = [];
    foreach (Db::all(
        "SELECT seller, SUM(outcome = 'converted') AS members, SUM(outcome = 'trial') AS trials,
            COALESCE(SUM(paid_now + next_paid), 0) AS taken
         FROM sales WHERE sale_date >= ? GROUP BY seller ORDER BY members DESC",
        [$week]
    ) as $r) {
        $by[$r['seller']] = $r;
    }
    $today = $seller ? Db::one(
        "SELECT SUM(outcome = 'converted') AS members, SUM(outcome = 'trial') AS trials FROM sales WHERE sale_date = CURDATE() AND seller = ?",
        [$seller]
    ) : null;
    $o2o = dash_o2o_by_seller($week);
    foreach (array_keys($o2o) as $who) {
        $by[$who] ??= ['members' => 0, 'trials' => 0, 'taken' => 0];
    }
    $o2oToday = $seller ? (dash_o2o_by_seller(date('Y-m-d'))[$seller] ?? null) : null;
    return ['seller' => $seller, 'week' => $week, 'by' => $by, 'today' => $today, 'o2o' => $o2o, 'o2o_today' => $o2oToday];
}

function dash_panel_links_waiting(): array
{
    $seller = dash_my_seller();
    return ['seller' => $seller, 'rows' => Db::all(
        "SELECT s.*, f.name AS family, " . SALE_OWING_SQL . " AS owing FROM sales s
         LEFT JOIN families f ON f.id = s.family_id LEFT JOIN invoices inv ON inv.id = s.invoice_id
         WHERE s.outcome IN ('converted','trial') AND s.payment IN ('link','cash','part') AND " . SALE_OWING_SQL . " > 0
           " . ($seller ? 'AND s.seller = ' . Db::pdo()->quote($seller) : '') . "
         ORDER BY COALESCE(s.link_due_on, s.sale_date) LIMIT 100"
    )];
}

function dash_panel_new_enquiries(): array
{
    // Current "New Enquiry" families (from the website or 6B) that haven't been sold to yet, uncalled first.
    $where = "f.membership_status = 'New Enquiry' AND NOT EXISTS (SELECT 1 FROM sales s WHERE s.family_id = f.id)";
    $rows = Db::all(
        "SELECT f.id, f.name, f.phone, f.membership_status, f.created_at, f.legacy_id,
            (SELECT MAX(called_at) FROM calls cl WHERE cl.family_id = f.id) AS last_call,
            (SELECT COUNT(*) FROM calls cl WHERE cl.family_id = f.id) AS calls
         FROM families f WHERE $where
         ORDER BY last_call IS NOT NULL, f.created_at DESC, f.id DESC LIMIT 100"
    );
    return [
        'rows' => $rows,
        'total' => (int) Db::value("SELECT COUNT(*) FROM families f WHERE $where"),
        'uncalled' => (int) Db::value("SELECT COUNT(*) FROM families f WHERE $where AND NOT EXISTS (SELECT 1 FROM calls cl WHERE cl.family_id = f.id)"),
        'web_tasks' => (int) Db::value("SELECT COUNT(*) FROM tasks WHERE done_at IS NULL AND board = 'Web enquiries'"),
    ];
}

function dash_panel_hot_leads(): array
{
    return ['rows' => Db::all(
        "SELECT f.id, f.name, f.phone, f.membership_status,
            (SELECT MAX(called_at) FROM calls cl WHERE cl.family_id = f.id) AS last_call
         FROM families f WHERE f.hot_lead = 1
         ORDER BY last_call IS NOT NULL, last_call, f.id DESC LIMIT 100"
    )];
}

function dash_panel_trialists(): array
{
    return ['rows' => Db::all(
        "SELECT f.id, f.name, f.phone,
            (SELECT MAX(s.sale_date) FROM sales s WHERE s.family_id = f.id AND s.outcome = 'trial') AS trial_on,
            (SELECT s.seller FROM sales s WHERE s.family_id = f.id AND s.outcome = 'trial' ORDER BY s.sale_date DESC LIMIT 1) AS seller,
            (SELECT MAX(called_at) FROM calls cl WHERE cl.family_id = f.id) AS last_call
         FROM families f WHERE f.membership_status = 'TRIALIST'
         ORDER BY trial_on IS NULL, trial_on LIMIT 100"
    )];
}

function dash_panel_money(): array
{
    $week = sales_monday(date('Y-m-d'));
    [$termFrom, $termTo, $termLabel] = term_range(date('Y-m-d'));
    $paidIn = fn(string $from) => (float) Db::value(
        'SELECT COALESCE(SUM(amount), 0) FROM invoice_payments WHERE paid_on BETWEEN ? AND CURDATE()', [$from]
    );
    // Invoices for classes running this term (however early they were raised)
    $term = Db::one(
        "SELECT COUNT(*) AS n, COALESCE(SUM(i.total), 0) AS raised, COALESCE(SUM(i.paid_amount), 0) AS paid
         FROM invoices i JOIN programmes p ON p.id = i.programme_id
         WHERE i.status <> 'void' AND p.starts_on <= ? AND (p.ends_on IS NULL OR p.ends_on >= ?)",
        [$termTo, $termFrom]
    );
    return [
        'week' => $paidIn($week),
        'month' => $paidIn(date('Y-m-01')),
        'unpaid' => unpaid_summary(),
        'dd_failed' => Db::one('SELECT COUNT(*) AS n, COALESCE(SUM(owed), 0) AS owed FROM dd_failures WHERE resolved_at IS NULL'),
        'term' => $term,
        'term_label' => $termLabel,
    ];
}

function dash_panel_members(): array
{
    // Lapsed Members / Paid Lapse classes are left out so a lapsing child still in their class only counts once (3 Nov 2026);
    // 29 Dec 2026: the same real-class rule as everywhere else (New Members and other lists left out too)
    $live = real_class_sql('p');
    $classes = Db::all(
        "SELECT p.id, p.capacity, (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active') AS enrolled
         FROM programmes p WHERE $live"
    );
    $capacity = array_sum(array_map(fn($c) => (int) $c['capacity'], $classes));
    $placesInCapped = array_sum(array_map(fn($c) => (int) $c['capacity'] > 0 ? min((int) $c['enrolled'], (int) $c['capacity']) : 0, $classes));
    return [
        'places' => array_sum(array_map(fn($c) => (int) $c['enrolled'], $classes)),
        'children' => (int) Db::value("SELECT COUNT(DISTINCT e.child_id) FROM enrolments e JOIN programmes p ON p.id = e.programme_id WHERE e.status = 'active' AND $live"),
        'classes' => count($classes),
        'full' => count(array_filter($classes, fn($c) => (int) $c['capacity'] > 0 && (int) $c['enrolled'] >= (int) $c['capacity'])),
        'capacity' => $capacity,
        'fill' => $capacity > 0 ? round($placesInCapped / $capacity * 100) : null,
        'spaces' => max(0, $capacity - $placesInCapped),
        'not_renewing' => (int) Db::value(
            "SELECT COUNT(*) FROM enrolments e JOIN programmes p ON p.id = e.programme_id WHERE e.status = 'active' AND e.not_renewing = 1 AND $live"
        ),
        'new_this_month' => (int) Db::value("SELECT COUNT(*) FROM sales WHERE outcome = 'converted' AND sale_date >= ?", [date('Y-m-01')]),
        'not_back' => function_exists('dash_term_lapses') && ($lp = dash_term_lapses()) ? $lp['families'] : null,
    ];
}

function dash_panel_sales_overview(): array
{
    $week = sales_monday(date('Y-m-d'));
    $rows = [];
    foreach ([['week', $week], ['month', date('Y-m-01')]] as [$k, $from]) {
        foreach (Db::all(
            "SELECT seller, SUM(outcome = 'converted') AS members, SUM(outcome = 'trial') AS trials,
                COALESCE(SUM(paid_now + next_paid), 0) AS taken FROM sales WHERE sale_date >= ? GROUP BY seller",
            [$from]
        ) as $r) {
            $rows[$r['seller']][$k] = $r;
        }
    }
    $o2o = ['week' => dash_o2o_by_seller($week), 'month' => dash_o2o_by_seller(date('Y-m-01'))];
    foreach ($o2o as $k => $list) {
        foreach ($list as $who => $t) {
            $rows[$who]['o2o_' . $k] = $t;
        }
    }
    foreach (sales_people() as $p) {
        $rows[$p] ??= [];
    }
    uasort($rows, fn($a, $b) => ((int) ($b['week']['members'] ?? 0) <=> (int) ($a['week']['members'] ?? 0)) ?: ((int) ($b['month']['members'] ?? 0) <=> (int) ($a['month']['members'] ?? 0)));
    return ['rows' => $rows];
}

function dash_panel_wages(): array
{
    $week = sales_monday(date('Y-m-d'));
    [$weeks] = wages_data($week, date('Y-m-d', strtotime($week . ' +6 days')));
    [$termFrom, $termTo, $termLabel] = term_range(date('Y-m-d'));
    [$termWeeks] = wages_data($termFrom, $termTo);
    return [
        'week' => (float) array_sum(array_column($weeks, 'cost')),
        'sessions' => (int) array_sum(array_column($weeks, 'sessions')),
        'missing' => (int) array_sum(array_column($weeks, 'missing')),
        'term' => (float) array_sum(array_column($termWeeks, 'cost')),
        'term_label' => $termLabel,
        'min' => setting('wage_budget_min', ''),
        'max' => setting('wage_budget_max', ''),
    ];
}

function dash_panel_todays_classes(): array
{
    $today = strtolower(date('l'));
    return ['rows' => Db::all(
        "SELECT p.id, p.name,
            (SELECT COUNT(*) FROM enrolments e WHERE e.programme_id = p.id AND e.status = 'active') AS enrolled,
            (SELECT COUNT(*) FROM sessions s WHERE s.programme_id = p.id AND s.session_date = CURDATE()) AS taken
         FROM programmes p
         WHERE p.status = 'live' AND p.archived = 0 AND (LOWER(p.day_of_week) = ? OR LOWER(p.name) LIKE ?)
         ORDER BY p.name",
        [$today, '%' . substr($today, 0, 3) . '%']
    )];
}

function dash_panel_absences(): array
{
    return ['rows' => repeat_absences()];
}

function dash_panel_birthdays(): array
{
    return ['rows' => upcoming_birthdays()];
}

function dash_panel_kit(): array
{
    return ['rows' => kit_to_collect()];
}

/** Registers not submitted (coach registers). */
function dash_panel_registers(): array
{
    return ['rows' => registers_missing()];
}
