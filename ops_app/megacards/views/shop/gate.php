<?php
/** @var array $settings @var string $gateError @var array $keep */
$title = 'Members only · Catalan Mega Cards';
$showNav = false;
$stageClass = 'stage-short';
require __DIR__ . '/_head.php';
?>
</div>
<main id="main" class="wrap gate">
  <div class="panel gate-panel">
    <p class="pill-sun">CATALAN MEMBERS ONLY</p>
    <h1>Catalan Mega Cards</h1>
    <p class="lead">Mega Cards are just for Catalan Soccer families. Enter the members' code from our email to see the cards.</p>
    <?php if ($gateError !== ''): ?>
      <p class="error-box" role="alert" id="code-err"><?= e($gateError) ?></p>
    <?php endif; ?>
    <form method="post" action="./" class="gate-form">
      <input type="hidden" name="do" value="unlock">
      <?php foreach ($keep as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
      <label for="code">Members' code</label>
      <div class="gate-row">
        <input id="code" name="code" type="text" required maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="e.g. MEGA-1234"<?= $gateError !== '' ? ' aria-invalid="true" aria-describedby="code-err"' : '' ?>>
        <button class="btn btn-red" type="submit">Open the shop</button>
      </div>
    </form>
    <p class="muted small">Can't find the code? Call or WhatsApp <a href="tel:07378342588">07378&nbsp;342588</a> or email <a href="mailto:inbox@catalansoccer.com">inbox@catalansoccer.com</a>.</p>
  </div>
</main>
<?php require __DIR__ . '/_foot.php';
