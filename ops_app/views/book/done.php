<h1>Thank you, booking received</h1>
<div class="bk-card">
  <p>We've received your booking for <b><?= e(implode(' and ', array_column($kids, 'first_name'))) ?></b>.</p>
  <p>Your <?= money($total) ?> booking fee is <b>held on your card, not taken</b>. We'll check your booking and confirm it shortly, usually within 24 hours,
    and email you everything you need for the first session.</p>
  <p>Once your place is confirmed, a member of our team will be in touch to arrange the remaining amount owed for the term and to set up your payments.</p>
  <p class="bk-small">We've sent a copy to <?= e($b['email']) ?>. Your reference is <?= e(strtoupper(substr($b['ref'], 0, 8))) ?>.</p>
</div>
<p><a href="https://catalansoccer.com">Back to catalansoccer.com</a></p>
