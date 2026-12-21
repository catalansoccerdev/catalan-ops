<?php /* 18 Dec 2026: coaches add 1-1s themselves; the office approves them. Needs $me. */
$o2oReqPending = function_exists('o2oreq_table') ? (function () use ($me) { o2oreq_table(); return (int) Db::value("SELECT COUNT(*) FROM one2one_requests WHERE staff_id = ? AND status = 'pending'", [(int) $me['id']]); })() : 0; ?>
<div class="cl-card cl-hol-link">
  <h2 class="cl-h">&#9917; 1-1 not on your shifts?</h2>
  <p>Booked one directly with a parent, or did one that never got added? Add it here for the office to approve.<?= $o2oReqPending ? ' <b>' . $o2oReqPending . ' waiting for the office.</b>' : '' ?></p>
  <a class="cl-btn" href="/coach/one2one">Add a 1-1</a>
</div>
