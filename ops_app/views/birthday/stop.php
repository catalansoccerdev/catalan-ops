<?php /* Public: "Stop these emails" from the birthday present email (controllers/birthdaymail.php) */ ?>
<?php if (!$ok): ?>
  <h1>Link not recognised</h1>
  <div class="bk-card"><p>That link doesn't look right. To stop birthday emails, reply to the email or contact us at inbox@catalansoccer.com and we'll sort it.</p></div>
<?php elseif ($done): ?>
  <h1>Done</h1>
  <div class="bk-card"><p>We won't send you any more birthday present ideas. Emails about your child's classes, payments and camps still come as normal.</p></div>
<?php else: ?>
  <h1>Birthday emails</h1>
  <div class="bk-card">
    <p>A few weeks before your child's birthday we send a present idea or two. Press the button and we'll stop.</p>
    <form method="post" action="/birthday-emails/stop/<?= (int) $fid ?>" class="bk-form"><?= csrf_field() ?><input type="hidden" name="s" value="<?= e($sig) ?>">
      <button class="bk-btn">Stop birthday emails</button>
    </form>
  </div>
<?php endif; ?>
