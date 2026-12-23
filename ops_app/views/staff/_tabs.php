<?php $p = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH); ?>
<nav class="tabs">
  <a href="/rota" class="<?= $p === '/rota' ? 'active' : '' ?>">Weekly rota</a>
  <a href="/staff" class="<?= $p === '/staff' || preg_match('#^/staff/\d#', $p) || $p === '/staff/new' ? 'active' : '' ?>">Staff</a>
  <a href="/onboarding" class="<?= str_starts_with($p, '/onboarding') ? 'active' : '' ?>">Coach onboarding<?php $onbN = function_exists('onb_office_count') ? onb_office_count() : 0; if ($onbN): ?> <span class="badge warn"><?= $onbN ?></span><?php endif; ?></a>
  <a href="/rota/closed" class="<?= $p === '/rota/closed' ? 'active' : '' ?>">Closed days</a>
  <a href="/staff/leave" class="<?= str_starts_with($p, '/staff/leave') ? 'active' : '' ?>">Holidays &amp; sickness<?php $lrN = function_exists('leave_requests_pending_count') ? leave_requests_pending_count() : 0; if ($lrN): ?> <span class="badge warn"><?= $lrN ?></span><?php endif; ?></a>
<?php if (Auth::canSeeStaffPay()): ?><a href="/wages" class="<?= $p === '/wages' ? 'active' : '' ?>">Wage bill</a><?php endif; ?><?php if (Auth::canSeeCoachInvoices()): ?><a href="/wages/invoices" class="<?= $p === '/wages/invoices' ? 'active' : '' ?>">Coach invoices</a><?php endif; ?>
  <?php if (Auth::isAdmin()): ?><a href="/staff/import" class="<?= $p === '/staff/import' ? 'active' : '' ?>">Import rota from sheet</a><?php endif; ?>
</nav>
