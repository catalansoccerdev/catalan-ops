<?php
$code = fn(?string $n) => $n ? (preg_match('/^\s*([A-Za-z]{1,3}\d+)\./', $n, $m) ? $m[1] : '') : '';
$age = fn(?string $n) => $n ? (preg_match('/\b(NINO\/SUPER|SUPER\/MINI|MINI\/MAESTROS|NINOS?|SUPER|MINI|MAESTROS?)\s*$/i', $n, $m) ? strtoupper($m[1]) : '') : '';
$byDate = [];
foreach ($gaps as $g) { $byDate[$g['date']][] = $g; }
$statusLabel = ['offered' => 'Offered, waiting for the office', 'accepted' => 'Accepted: you\'re on', 'declined' => 'Not needed this time', 'closed' => 'Covered by someone else', 'withdrawn' => 'Withdrawn'];
?>
<header class="cl-top"><meta charset="utf-8">
  <div>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1>Cover <span>gaps</span></h1>
  </div>
  <div class="cl-datepick">
    <span class="cl-viewtoggle"><a href="/coach/rota">List</a><a href="/coach/rota?view=grid">See grid</a><a href="/coach/gaps" class="on">Gaps<?= $gaps ? ' (' . count($gaps) . ')' : '' ?></a></span>
  </div>
</header>
<main class="cl-wrap">
  <?php if (!$me): ?>
    <p class="cl-muted"><a class="cl-link" href="/coach/me">Sign in to My shifts</a> to offer to cover a session.</p>
  <?php else: ?>
    <p class="cl-muted">Signed in as <?= e($me['name']) ?>. Sessions on the published rota (next 6 weeks) that still need a coach. Offer to cover and the office will confirm.</p>
  <?php endif; ?>
  <?php if (!$gaps): ?><p class="cl-muted">No gaps right now. Every published session has a lead and an assistant.</p><?php endif; ?>
  <?php foreach ($byDate as $date => $list): ?>
    <h2 class="cl-h"><?= e(fdate($date, 'l')) ?> <span><?= e(fdate($date, 'j F')) ?></span></h2>
    <div class="cl-list">
      <?php foreach ($list as $g): $key = $g['date'] . '|' . $g['time'] . '|' . $g['pitch'] . '|' . $g['short']; $mine_o = $mine[$key] ?? ($mine[$g['date'] . '|' . $g['time'] . '|' . $g['pitch'] . '|' . ($g['short'] === 'lead' ? 'assistant' : 'lead')] ?? null); ?>
        <div class="cl-reg gap">
          <span class="t"><?= e(time_label($g['time'])) ?><?= $g['pitch'] !== '' ? ' · Pitch ' . e($g['pitch']) : '' ?><?= $g['class'] ? ' · ' . e(trim($code($g['class']) . ' ' . $age($g['class']))) : '' ?>
            <span class="cl-tag todo"><?= $g['short'] === 'lead' ? 'Needs a lead coach' : 'Needs an assistant' ?></span></span>
          <span class="m">
            <?php foreach ($g['people'] as $r): if ($r['status'] !== 'planned') continue; ?><b class="blk <?= $r['role'] === 'lead' ? 'lead' : 'asst' ?>"><?= e($r['staff_name']) ?></b><?php endforeach; ?>
          </span>
          <?php if ($me): ?>
            <?php if ($mine_o && $mine_o['status'] === 'offered'): ?>
              <span class="s"><span class="cl-tag good">You've offered</span>
                <form method="post" action="/coach/offer/<?= (int) $mine_o['id'] ?>/withdraw" class="cl-inline"><?= csrf_field() ?><button class="cl-link">Withdraw</button></form></span>
            <?php else: ?>
              <form method="post" action="/coach/offer" class="cl-offer"><?= csrf_field() ?>
                <input type="hidden" name="date" value="<?= e($g['date']) ?>"><input type="hidden" name="time" value="<?= e(substr($g['time'], 0, 5)) ?>"><input type="hidden" name="pitch" value="<?= e($g['pitch']) ?>">
                <select name="role" aria-label="As"><option value="<?= $g['short'] ?>"><?= $g['short'] === 'lead' ? 'As lead coach' : 'As assistant' ?></option><option value="<?= $g['short'] === 'lead' ? 'assistant' : 'lead' ?>"><?= $g['short'] === 'lead' ? 'As assistant' : 'As lead coach' ?></option></select>
                <input name="note" maxlength="200" placeholder="Note (optional)" aria-label="Note">
                <button class="cl-btn primary">I can cover this</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
  <?php $done = array_filter($mine, fn($o) => $o['status'] !== 'offered'); if ($me && $done): ?>
    <h2 class="cl-h">Your offers</h2>
    <div class="cl-list">
      <?php foreach ($done as $o): ?>
        <div class="cl-reg <?= $o['status'] === 'accepted' ? 'done' : 'off' ?>"><span class="t"><?= e(fdate($o['shift_date'], 'D j M')) ?> · <?= e(time_label($o['start_time'])) ?><?= $o['pitch'] !== '' ? ' · Pitch ' . e($o['pitch']) : '' ?></span>
          <span class="m"><?= $o['role'] === 'lead' ? 'Lead' : 'Assistant' ?> · <?= e($statusLabel[$o['status']] ?? $o['status']) ?></span></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
