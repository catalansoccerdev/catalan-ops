<?php
/* New Masterclass (9 Dec 2026). Needs $events, $counts (per Masterclass: all / paid / came), $from (the one to copy from by default). */
$src = $events[$from] ?? null;
?>
<link rel="stylesheet" href="/assets/masterclass.css?v=3">
<div class="cc cc-page cc-skin mc">
  <p class="crumbs"><a href="<?= e(mc_url()) ?>">Masterclass</a> › New masterclass</p>
  <div class="cc-head"><div><h1>New masterclass</h1>
    <p class="muted small">Start a new one and bring across what you want from an earlier Masterclass. The earlier one stays as it is.</p></div></div>

  <form method="post" action="/masterclass/new" class="stack mc-new"><?= csrf_field() ?>
    <section class="card cc-form stack">
      <h2>The new one</h2>
      <div class="row">
        <label>Name<input name="title" value="<?= e((string) ($src['s']['title'] ?? 'Catalan Masterclass')) ?>" size="24" required></label>
        <label>Date<input type="date" name="event_date"></label>
        <label>Book by {deadline}<input name="deadline" placeholder="e.g. Sunday 4 April" size="18"></label>
        <label>Run by {coaches}<input name="coaches" value="<?= e((string) ($src['s']['coaches'] ?? '')) ?>" placeholder="e.g. Maki and Olly" size="20"></label>
      </div>
    </section>

    <section class="card cc-form stack">
      <h2>Bring across from</h2>
      <?php if (!$events): ?><p class="muted">There isn't an earlier Masterclass yet.</p><?php else: ?>
      <label>Earlier Masterclass
        <select name="copy_from">
          <option value="0">Nothing: start from scratch</option>
          <?php foreach (array_reverse($events, true) as $id => $x): $n = $counts[$id]; ?>
            <option value="<?= (int) $id ?>"<?= (int) $id === (int) $from ? ' selected' : '' ?>><?= e(mc_event_label($x) . ' · ' . $n['all'] . ' players, ' . $n['paid'] . ' paid, ' . $n['came'] . ' came') ?></option>
          <?php endforeach; ?>
        </select></label>
      <label class="inline"><input type="checkbox" name="copy_details" value="1" checked> <span><b>Details:</b> times, price, places, ages, class-list ages, costs and who runs it</span></label>
      <label class="inline"><input type="checkbox" name="copy_emails" value="1" checked> <span><b>Emails:</b> your edited wording, with the planned dates moved to fit the new date
        (unticked: the original wording)</span></label>
      <fieldset class="mc-who">
        <legend><b>Players</b> (they come across as Picked, not paid, at the new price, with who picked them, their class and group)</legend>
        <label class="inline"><input type="radio" name="players" value="none"> None: I'll pick new players</label>
        <label class="inline"><input type="radio" name="players" value="all" checked> Everyone on it (not declined or cancelled)</label>
        <label class="inline"><input type="radio" name="players" value="paid"> Only those who paid</label>
        <label class="inline"><input type="radio" name="players" value="came"> Only those who came on the day</label>
      </fieldset>
      <p class="small muted">The numbers for each earlier Masterclass are in the list above (players, paid, came).
        Not brought across: the Stripe link, the voucher link, notes, payments and emails already sent. Each Masterclass needs its own Stripe link.</p>
      <?php endif; ?>
    </section>
    <div class="actions"><button class="primary">Make the new masterclass</button><a class="btn" href="<?= e(mc_url()) ?>">Cancel</a></div>
  </form>
</div>
<script src="/assets/masterclass.js?v=1" defer></script>
