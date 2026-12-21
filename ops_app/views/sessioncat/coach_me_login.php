<header class="cl-top">
  <div>
    <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
    <h1>My <span>shifts</span></h1>
  </div>
</header>
<main class="cl-wrap">
  <p class="cl-muted">See your own sessions and pay for the month, so your invoice matches the rota. Sign in with the personal PIN the office gave you.</p>
  <?php if ($error): ?><p class="cl-error"><?= e($error) ?></p><?php endif; ?>
  <?php if (!$coaches): ?><p class="cl-muted">No personal PINs have been set up yet. Ask the office.</p><?php else: ?>
  <form method="post" action="/coach/me" class="cl-pin-form"><?= csrf_field() ?>
    <label>Your name
      <select name="staff_id" required><option value="">Choose…</option>
        <?php foreach ($coaches as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
      </select></label>
    <label>Personal PIN <input class="cl-pin" name="pin" inputmode="numeric" autocomplete="off" maxlength="8" required></label>
    <button class="cl-btn">Show my shifts</button>
  </form>
  <?php endif; ?>
</main>
