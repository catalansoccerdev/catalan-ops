<?php $p = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH); ?>
<nav class="tabs">
  <a href="/admin/users" class="<?= $p === '/admin/users' ? 'active' : '' ?>">Staff logins</a>
  <a href="/admin/web-enquiries" class="<?= $p === '/admin/web-enquiries' ? 'active' : '' ?>">Website enquiries</a>
  <a href="/admin/meta" class="<?= $p === '/admin/meta' ? 'active' : '' ?>">Meta leads</a>
  <a href="/admin/import-csv" class="<?= $p === '/admin/import-csv' ? 'active' : '' ?>">Import CRM export (CSV)</a>
  <a href="/admin/import" class="<?= $p === '/admin/import' ? 'active' : '' ?>">Import from old CRM</a>
  <a href="/admin/sms" class="<?= $p === '/admin/sms' ? 'active' : '' ?>">SMS</a>
  <a href="/admin/statuses" class="<?= $p === '/admin/statuses' ? 'active' : '' ?>">Customer statuses</a>
  <a href="/admin/cs-numbers" class="<?= $p === '/admin/cs-numbers' ? 'active' : '' ?>">CS numbers</a>
  <a href="/admin/6b-calls" class="<?= $p === '/admin/6b-calls' ? 'active' : '' ?>">6B call history</a>
  <a href="/admin/6b-archive" class="<?= $p === '/admin/6b-archive' ? 'active' : '' ?>">6B archive</a>
<a href="/admin/camp-check" class="<?= $p === '/admin/camp-check' ? 'active' : '' ?>">Camp cross-check</a>
  <a href="/admin/dd-emails" class="<?= $p === '/admin/dd-emails' ? 'active' : '' ?>">DD set-up emails</a>
  <a href="/admin/customer-emails" class="<?= $p === '/admin/customer-emails' ? 'active' : '' ?>">Customer emails</a>
  <a href="/admin/camp-emails" class="<?= $p === '/admin/camp-emails' ? 'active' : '' ?>">Camp emails</a>
  <a href="/admin/payment-dates" class="<?= $p === '/admin/payment-dates' ? 'active' : '' ?>">Payment dates</a>
  <a href="/admin/parent-account" class="<?= $p === '/admin/parent-account' ? 'active' : '' ?>">Parent account payments</a>
  <a href="/admin/birthday-email" class="<?= $p === '/admin/birthday-email' ? 'active' : '' ?>">Birthday email</a>
  <a href="/admin/parent-launch" class="<?= $p === '/admin/parent-launch' ? 'active' : '' ?>">Parent account launch</a>
  <a href="/player-reports#ai">AI writing (player reports)</a>
  <a href="/setup">Database updates</a>
</nav>
