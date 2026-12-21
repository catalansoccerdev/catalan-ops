<?php
/* Emails tab (16 Nov 2026): email notes and emails to inbox@ for this family, newest first. Long emails fold away. */
$emItems = [];
foreach ($notes as $n) {
    if (function_exists('family_note_is_email') && family_note_is_email($n)) {
        $emItems[] = ['at' => $n['created_at'], 'who' => $n['author'] ?? '', 'subject' => '', 'body' => (string) $n['body'], 'cat' => ''];
    }
}
if (function_exists('custmail_for_family')) {
    foreach (custmail_for_family((int) $family['id']) as $m) {
        $emItems[] = ['at' => $m['received_at'], 'who' => (string) ($m['from_name'] ?: $m['from_addr']), 'subject' => (string) $m['subject'], 'body' => (string) $m['body'], 'cat' => (string) $m['category']];
    }
}
usort($emItems, fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
$emShow = 30;
$emRow = function (array $f): string {
    $body = trim($f['body']);
    $short = mb_strlen($body) > 400;
    $h = '<div class="note comms-email"><div class="meta"><span class="comms-icon">&#9993;</span> ' . ($f['cat'] !== '' && function_exists('custmail_badge') ? custmail_badge($f['cat']) . ' ' : '')
        . e($f['who']) . ' · ' . fdate($f['at'], 'j M Y H:i') . '</div>'
        . ($f['subject'] !== '' ? '<b>' . e($f['subject']) . '</b><br>' : '');
    if ($short) {
        $h .= '<details class="em-fold"><summary>' . e(mb_strimwidth(preg_replace('/\s+/', ' ', $body), 0, 220, '…')) . '</summary>' . nl2br(e($body)) . '</details>';
    } else {
        $h .= nl2br(e($body));
    }
    return $h . '</div>';
};
?>
<section class="card">
  <div class="card-head"><h2>Email history <span class="small muted"><?= count($emItems) ?></span></h2></div>
  <?php if (!$emItems): ?><p class="small muted">No email notes for this family yet.</p><?php endif; ?>
  <?php foreach (array_slice($emItems, 0, $emShow) as $f) { echo $emRow($f); } ?>
  <?php if (count($emItems) > $emShow): ?>
    <details><summary class="small">Show <?= count($emItems) - $emShow ?> older emails</summary>
      <?php foreach (array_slice($emItems, $emShow) as $f) { echo $emRow($f); } ?>
    </details>
  <?php endif; ?>
</section>
