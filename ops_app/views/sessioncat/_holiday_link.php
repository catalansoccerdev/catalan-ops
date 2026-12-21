<?php /* Link to holiday requests on My shifts (5 Nov 2026). Needs $me. */
$holPending = function_exists('leave_requests_table') ? (function () use ($me) { leave_requests_table(); return (int) Db::value("SELECT COUNT(*) FROM leave_requests WHERE staff_id = ? AND status = 'pending'", [(int) $me['id']]); })() : 0; ?>
<div class="cl-card cl-hol-link">
  <h2 class="cl-h">&#127796; Time off</h2>
  <p>Need a day off? Ask at least a month before the shift. Requests aren't automatically accepted.<?= $holPending ? ' <b>' . $holPending . ' request' . ($holPending === 1 ? '' : 's') . ' waiting for the office.</b>' : '' ?></p>
  <a class="cl-btn" href="/coach/holiday">Request time off</a>
</div>
