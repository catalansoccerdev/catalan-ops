<?php /* Cards app: type a card code (14 Nov 2026; the code box tidies and checks as you type since 5 Dec 2026, assets/codebox.js). */ ?>
<section class="panel narrow">
  <h1>Add a card</h1>
  <?php if (ca_qr_printed()): ?>
  <p><b>Quickest:</b> point your phone camera at the QR code on the back of the card and tap the link.</p>
  <p>Or type the code printed under the QR code:</p>
  <?php else: ?>
  <p>Type in the code from the white box on the back of the card:</p>
  <?php endif; ?>
  <?php if ($error): ?><div class="flash bad"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= e(ca_url('/add')) ?>" class="stack">
    <?= ca_csrf_field() ?>
    <label>Card code
      <input class="code-input" name="code" value="<?= e($raw) ?>" required autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false" placeholder="K7P-4QM" maxlength="20" autofocus
        data-codebox data-alphabet="<?= e(CA_ALPHABET) ?>" aria-describedby="code-hint">
    </label>
    <p class="code-hint" id="code-hint" aria-live="polite">6 letters and numbers, like K7P-4QM.</p>
    <button class="btn big">Find my card</button>
  </form>
  <p class="small muted">Each card’s code works once, so it can only join one team.</p>
</section>
<script src="<?= e(ca_url('/assets/codebox.js?v=1')) ?>" defer></script>
