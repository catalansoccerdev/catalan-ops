<?php
/* Top-of-dashboard warning: money we can't bill by Direct Debit (no DD reference saved). 13 Nov 2026. */
$nodd = function_exists('dd_nodd_summary') ? dd_nodd_summary() : null;
if ($nodd && $nodd['total'] > 0): ?>
<section class="card nodd-banner">
  <div class="nodd-figure"><b><?= e(money($nodd['total'])) ?></b><span>can't be billed by Direct Debit</span></div>
  <div class="nodd-text">
    <p><b><?= (int) $nodd['families'] ?> famil<?= (int) $nodd['families'] === 1 ? 'y' : 'ies' ?></b> in next term's classes<?= $nodd['term'] ? ' (starting ' . e(fdate($nodd['term'], 'j M')) . ')' : '' ?> have no Direct Debit reference saved, so they won't be in the DD run.<?= $nodd['no_task'] ? ' <b>' . (int) $nodd['no_task'] . '</b> of them have no task on their account yet.' : '' ?></p>
    <p class="small muted">Get a DD set up (or another way to pay) and save the reference on their account. Updated <?= e(date('H:i', strtotime($nodd['at']))) ?>.</p>
  </div>
  <?php if (function_exists('dd_export_allowed') && dd_export_allowed()): ?><a class="btn primary" href="/invoices/dd-export#nc-noref">See who</a><?php endif; ?>
</section>
<?php endif; ?>
