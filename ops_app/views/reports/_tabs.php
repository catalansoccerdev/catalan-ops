<?php $p = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH); ?>
<nav class="tabs">
  <a href="/reports/unpaid" class="<?= $p === '/reports/unpaid' ? 'active' : '' ?>">Unpaid invoices</a>
  <a href="/reports/failed-dd" class="<?= $p === '/reports/failed-dd' ? 'active' : '' ?>">Failed Direct Debits</a>
  <a href="/reports/attendance" class="<?= $p === '/reports/attendance' ? 'active' : '' ?>">Attendance alerts</a>
  <a href="/reports/lapses" class="<?= $p === '/reports/lapses' ? 'active' : '' ?>">Lapses this term</a>
  <a href="/reports/lapsed" class="<?= $p === '/reports/lapsed' ? 'active' : '' ?>">Lapsed members</a>
  <a href="/reports/data-check" class="<?= $p === '/reports/data-check' ? 'active' : '' ?>">Data check</a>
  <a href="/reports/class-check" class="<?= $p === '/reports/class-check' ? 'active' : '' ?>">Class check against 6B</a>
  <a href="/reports/sales-closedown" class="<?= $p === '/reports/sales-closedown' ? 'active' : '' ?>">Sales closedown</a>
  <a href="/reports/payment-reminders" class="<?= $p === '/reports/payment-reminders' ? 'active' : '' ?>">Payment reminders</a>
  <a href="/reports/autopilot" class="<?= $p === '/reports/autopilot' ? 'active' : '' ?>">Autopilot</a>
  <a href="/reports/at-risk" class="<?= $p === '/reports/at-risk' ? 'active' : '' ?>">At risk</a>
  <a href="/reports/leavers" class="<?= $p === '/reports/leavers' ? 'active' : '' ?>">Leavers</a>
  <a href="/reports/funnel" class="<?= $p === '/reports/funnel' ? 'active' : '' ?>">Sales funnel</a>
  <a href="/reports/recruitment" class="<?= $p === '/reports/recruitment' ? 'active' : '' ?>">Recruitment</a>
  <?php if (Auth::canSeeFinance()): ?><a href="/reports/reconcile" class="<?= $p === '/reports/reconcile' ? 'active' : '' ?>">Reconciliation</a>
  <a href="/reports/stripe" class="<?= $p === '/reports/stripe' ? 'active' : '' ?>">Stripe</a>
  <a href="/reports/breathe" class="<?= $p === '/reports/breathe' ? 'active' : '' ?>">Breathe</a>
  <a href="/reports/forecast" class="<?= $p === '/reports/forecast' ? 'active' : '' ?>">Forecast</a><?php endif; ?>
  <?php if (function_exists('pl_allowed') && pl_allowed()): ?><a href="/reports/pl" class="<?= $p === '/reports/pl' ? 'active' : '' ?>">Profit and loss</a><?php endif; ?>
</nav>