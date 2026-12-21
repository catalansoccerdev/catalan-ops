<main class="cl-pin">
  <div class="cl-eyebrow">Catalan Soccer / Coaching Lab</div>
  <h1>Session catalogue</h1>
  <p class="cl-muted">Enter the coach PIN to open the sessions.</p>
  <?php if ($error): ?><p class="cl-error" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post" action="/coach/unlock" class="cl-pin-form"><?= csrf_field() ?>
    <input name="pin" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="8" autocomplete="off" required autofocus aria-label="Coach PIN" placeholder="••••">
    <button class="cl-btn primary">Open</button>
  </form>
  <?php if ($noPin): ?><p class="cl-muted small">The PIN hasn't been set yet. Staff can set it in Ops → Sessions.</p><?php endif; ?>
  <p class="cl-muted small">Staff logged in to Ops don't need the PIN. <a href="/login">Ops login</a></p>
</main>
