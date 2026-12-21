<?php
declare(strict_types=1);

/*
 * Payment pills in Ops (25 Nov 2026, parent portal stage 1). The rules live in portal/pills.php, shared with the
 * parent portal, so staff and parents always see the same pills.
 *   - pills_family_card(): the "Payment pills" card on a family page (amounts in the hover text for finance logins only).
 *   - GET/POST /admin/payment-dates: each term's payment dates and the instalment amounts the pills use.
 */

require_once APP_ROOT . '/portal/pills.php';

/** The pills card on a family page. */
function pills_family_card(int $fid): string
{
    try {
        $data = pills_for_family(Db::pdo(), $fid);
    } catch (Throwable $ex) {
        error_log('pills: ' . $ex->getMessage());
        return '';
    }
    $plan = $data['plan'];
    $finance = Auth::canSeeFinance();
    $planName = PILLS_PLANS[$plan['key']] ?? $plan['key'];
    $how = [
        'full' => 'from the Full term payer reference',
        'pay3' => 'from the Option 3 (3-way split) reference',
        'monthly' => 'recurring card' . ($plan['rc_day'] ? ' on the ' . pills_ordinal_day((int) $plan['rc_day']) : ', no card day set (1st assumed)'),
        'annual' => 'from the ANNUAL payment reference',
        'cash' => 'from the CASH payment reference',
        'split' => 'no plan set, so the usual half-term split',
    ][$plan['key']] ?? '';
    ob_start(); ?>
<section class="card" id="pills">
  <div class="card-head"><h2>Payment pills</h2><a class="small muted" href="/admin/payment-dates">Payment dates</a></div>
  <p class="small muted">Plan: <b><?= e($planName) ?></b> (<?= e($how) ?>)<?= $plan['declined'] ? ' · <span class="badge bad">CARD DECLINED</span>' : '' ?>.
    Parents see these pills in their parent account, never the amounts.</p>
  <?php if (!$data['terms']): ?>
    <p class="muted">No class invoices for this term or next term.</p>
  <?php endif; ?>
  <?php foreach ($data['terms'] as $term): ?>
    <h3 class="pp-term"><?= e($term['label']) ?></h3>
    <ul class="plainlist pp-list">
      <?php foreach ($term['rows'] as $r): ?>
        <li>
          <b><?= e($r['child'] !== '' ? $r['child'] : 'Family') ?></b> <span class="small muted"><?= e($r['class']) ?></span>
          <div class="pp-row"><?php foreach ($r['pills'] as $p): ?><?= pills_badge($p, $finance) ?><?php endforeach; ?></div>
          <?php if ($r['next_due'] && $r['status'] !== 'paid'): ?><span class="small muted">Next payment due <?= e(pills_short_date($r['next_due'])) ?></span><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endforeach; ?>
</section>
<?php
    return (string) ob_get_clean();
}

function pills_ordinal_day(int $n): string
{
    $s = ($n % 100 >= 11 && $n % 100 <= 13) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');
    return $n . $s;
}

/** One pill. Hover text: what it is, when it's due and (finance logins only) the amount. */
function pills_badge(array $p, bool $withAmount): string
{
    $state = ['paid' => 'Paid', 'todo' => 'Still to come', 'failed' => 'Payment failed, being chased'][$p['state']] ?? '';
    $title = $p['label'] . ': ' . $state
        . ($p['due'] ? ' · due ' . pills_short_date($p['due']) : '')
        . ($withAmount ? ' · £' . number_format((float) $p['amount'], 2) : '');
    return '<span class="pp pp-' . e($p['state']) . '" title="' . e($title) . '">' . e($p['label']) . '</span>';
}

/** The terms shown on the payment dates page: this term, the next two, and any saved. */
function pills_admin_terms(): array
{
    $cur = pills_term(date('Y-m-d'));
    $n1 = pills_next_term($cur[0]);
    $n2 = pills_next_term($n1[0]);
    $terms = [$cur[0] => $cur[2], $n1[0] => $n1[2], $n2[0] => $n2[2]];
    foreach (array_keys(pills_dates(Db::pdo())) as $k) {
        if ($k >= $cur[0] && !isset($terms[$k])) {
            $terms[$k] = pills_term($k)[2];
        }
    }
    ksort($terms);
    return $terms;
}

/** GET /admin/payment-dates */
function admin_payment_dates(): void
{
    Auth::require();
    render('admin/payment_dates', [
        'title' => 'Payment dates',
        'terms' => pills_admin_terms(),
        'dates' => pills_dates(Db::pdo()),
        'amounts' => pills_amounts(Db::pdo()),
        'canEdit' => Auth::isAdmin() || Auth::canSeeFinance(),
    ]);
}

/** POST /admin/payment-dates */
function admin_payment_dates_save(): void
{
    Auth::require();
    if (!Auth::isAdmin() && !Auth::canSeeFinance()) {
        http_response_code(403);
        exit('Only admins and finance logins can change payment dates.');
    }
    $saved = json_decode(setting('pay_dates', '{}'), true);
    $saved = is_array($saved) ? $saved : [];
    $keys = ['renewal', 'split2', 'pay3_2', 'pay3_3'];
    foreach ((array) ($_POST['d'] ?? []) as $term => $vals) {
        if (!preg_match('/^\d{4}-(01|04|09)-01$/', (string) $term) || !is_array($vals)) {
            continue;
        }
        $row = [];
        foreach ($keys as $k) {
            $v = trim((string) ($vals[$k] ?? ''));
            $row[$k] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        }
        $saved[$term] = $row;
    }
    ksort($saved);
    $put = fn(string $k, string $v) => Db::run('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
    $put('pay_dates', json_encode($saved));
    foreach (['pills_half' => 'half', 'pills_pay3' => 'pay3', 'pills_monthly' => 'monthly'] as $k => $f) {
        $v = (float) str_replace(['£', ','], '', (string) input($f, ''));
        if ($v > 0 && $v < 1000) {
            $put($k, number_format($v, 2, '.', ''));
        }
    }
    audit('payment_dates_saved', null, null, ['terms' => array_keys((array) ($_POST['d'] ?? []))]);
    flash('Payment dates saved.');
    redirect('/admin/payment-dates');
}
