<?php
$tFid = (int) $family['id'];
$tUnpaid = (int) Db::value("SELECT COUNT(*) FROM invoices WHERE family_id = ? AND status IN ('not_paid','part_paid')", [$tFid]);
$tInv = (int) Db::value("SELECT COUNT(*) FROM invoices WHERE family_id = ? AND status <> 'void'", [$tFid]);
$tLive = count(array_filter($enrolments, fn($x) => strtolower((string) $x['programme_status']) === 'live' && ($x['status'] ?? 'active') === 'active'));
try {
    $tCamps = (int) Db::value('SELECT COUNT(*) FROM camp_bookings WHERE family_id = ?', [$tFid]);
} catch (Throwable) {
    $tCamps = 0;
}
try {
    $tO2o = (int) Db::value("SELECT COUNT(*) FROM one2one_sessions WHERE family_id = ? AND status = 'booked' AND session_date >= CURDATE()", [$tFid]);
} catch (Throwable) {
    $tO2o = 0;
}
$tKit = isset($kitOrders) ? count($kitOrders) : 0;
$tEmailNotes = function_exists('family_note_is_email') ? count(array_filter($notes, 'family_note_is_email')) : 0;
$tComms = count($notes) - $tEmailNotes + count($calls);
try {
    $tEmails = (int) Db::value('SELECT COUNT(*) FROM mail_msgs WHERE family_id = ?', [$tFid]) + (int) Db::value('SELECT COUNT(*) FROM customer_emails WHERE family_id = ?', [$tFid]);
} catch (Throwable) {
    $tEmails = $tEmailNotes;
}
?>
<nav class="fam-tabs" aria-label="Family sections">
  <a href="#comms" data-tab="comms">Comms record<?= $tComms ? ' <span class="count">' . $tComms . '</span>' : '' ?></a>
  <a href="#emails" data-tab="emails">Emails<?= $tEmails ? ' <span class="count">' . number_format($tEmails) . '</span>' : '' ?></a>
  <a href="#classes" data-tab="classes">Classes<?= $tLive ? ' <span class="count">' . $tLive . ' live</span>' : '' ?></a>
  <a href="#camps" data-tab="camps">Camps<?= $tCamps ? ' <span class="count">' . $tCamps . '</span>' : '' ?></a>
  <a href="#one2one" data-tab="one2one">1-1s<?= $tO2o ? ' <span class="count">' . $tO2o . ' coming up</span>' : '' ?></a>
  <a href="#invoices" data-tab="invoices" class="<?= $tUnpaid ? 'tab-alert' : '' ?>">Invoices<?= $tUnpaid ? ' <span class="count">' . $tUnpaid . ' unpaid</span>' : ($tInv ? ' <span class="count">' . $tInv . '</span>' : '') ?></a>
  <a href="#credit" data-tab="credit">Credit<?= isset($credit) && $credit > 0.004 ? ' <span class="count">' . e(money($credit)) . '</span>' : '' ?></a>
  <a href="#kit" data-tab="kit">Kit<?= $tKit ? ' <span class="count">' . $tKit . '</span>' : '' ?></a>
</nav>
