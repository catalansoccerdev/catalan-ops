<?php
$__f=__FILE__; file_put_contents($__f,"<?php // done\n");
chdir("/home/catalans/ops_app"); $out=[]; ob_start();
try {

$A='/home/catalans/ops_app'; $PUB='/home/catalans/public_html/ops/public/assets'; $TAG='.bak-20261208-campui'; $created=[]; $backups=[];
$bk=function($f) use (&$backups,$TAG){ if(!isset($backups[$f])){ copy($f,$f.$TAG); $backups[$f]=$f.$TAG; } };
$rep=function($file,$old,$new) use ($bk){ $t=file_get_contents($file); if(str_contains($t,"\r\n")){$old=str_replace("\n","\r\n",$old);$new=str_replace("\n","\r\n",$new);} $n=substr_count($t,$old); if($n!==1) throw new RuntimeException(basename($file).": anchor x$n: ".substr($old,0,70)); $bk($file); file_put_contents($file,str_replace($old,$new,$t)); };
$cut=function($file,$startMark,$endMark,$new) use ($bk){ $t=file_get_contents($file); $s=strpos($t,$startMark); if($s===false) throw new RuntimeException(basename($file).': start mark'); $e=strpos($t,$endMark,$s); if($e===false) throw new RuntimeException(basename($file).': end mark'); if(substr_count($t,$startMark)!==1) throw new RuntimeException(basename($file).': start mark not unique'); $bk($file); file_put_contents($file, substr($t,0,$s).$new.substr($t,$e)); };
try {
  // 1. controller
  $ctl="$A/controllers/campedit.php"; if(is_file($ctl)) throw new RuntimeException('campedit exists');
  file_put_contents($ctl, <<<'PHPX'
<?php
declare(strict_types=1);

/*
 * Camp quick edits (8 Dec 2026, Matt): every booked camp day, on every screen, can be changed in one tap:
 * Early KO / Extra Time / lunch / free day on and off (this file), price (campprice.php) and cancel (camps.php).
 * Shared editor: views/camps/_bk.php. Changes that move the price are written to the camp account history.
 */
function camp_bk_prep(array $b): array
{
    $member = $b['child_id'] ? camp_is_member(['id' => $b['child_id'], 'camp_member' => $b['camp_member'] ?? 0]) : false;
    $fw = $b['child_id'] ? camp_full_week((int) $b['child_id'], $b['day']) : false;
    $paidCash = (float) $b['paid'] > 0 && ($b['pay_method'] ?? '') === 'cash';
    $b['member'] = $member;
    $b['price'] = camp_booking_price($b, $member, $paidCash ? 'cash' : 'card', $fw);
    $b['owed'] = max(0, round($b['price'] - (float) $b['paid'], 2));
    return $b;
}

function camps_booking_toggle(int $id): void
{
    Auth::require();
    $b = Db::one('SELECT b.*, c.first_name, c.camp_member FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id WHERE b.id = ?', [$id]) ?? not_found();
    $field = ['am' => 'addon_am', 'pm' => 'addon_pm', 'lunch' => 'had_lunch', 'free' => 'free_gift'][(string) input('field', '')] ?? null;
    $fallback = $b['family_id'] ? '/families/' . (int) $b['family_id'] . '/camps#b' . $id : '/camps/register?day=' . $b['day'] . '#b' . $id;
    if (!$field || (int) $b['cancelled']) {
        camp_back($fallback);
    }
    $before = camp_bk_prep($b);
    $on = (int) $b[$field] ? 0 : 1;
    Db::run("UPDATE camp_bookings SET $field = ?, updated_at = NOW() WHERE id = ?", [$on, $id]);
    if ($field !== 'had_lunch') {
        $b[$field] = $on;
        $after = camp_bk_prep($b);
        $what = ['addon_am' => 'Early KO', 'addon_pm' => 'Extra Time', 'free_gift' => 'Free day'][$field];
        $label = trim(($b['first_name'] ?? '') . ' ' . fdate($b['day'], 'D j M'));
        $priceTxt = abs($after['price'] - $before['price']) > 0.004 ? ' (' . money($before['price']) . ' → ' . money($after['price']) . ')' : '';
        if ($b['family_id']) {
            Db::insert('camp_ledger', ['family_id' => (int) $b['family_id'], 'child_id' => $b['child_id'], 'booking_id' => $id, 'at' => date('Y-m-d H:i:s'),
                'items' => "$what " . ($on ? 'added' : 'taken off') . ": $label$priceTxt", 'value' => 0, 'method' => 'adjust', 'user_id' => Auth::id()]);
        }
        audit('camp_booking_changed', 'child', (int) $b['child_id'], ['booking' => $id, $field => $on]);
        $set = $b['price_override'] !== null && $b['price_override'] !== '';
        flash("$what " . ($on ? 'added' : 'taken off') . " for $label." . ($priceTxt !== '' ? ' Now ' . money($after['price']) . '.' : '')
            . ($set ? ' The price is set by hand at ' . money((float) $b['price_override']) . ', so it didn\'t change: tap £ to adjust it.' : ''));
    }
    camp_back($fallback);
}
PHPX);
  $created[]=$ctl;
  // 2. shared editor
  $part="$A/views/camps/_bk.php"; if(is_file($part)) throw new RuntimeException('_bk exists');
  file_put_contents($part, <<<'VIEWX'
<?php /* Quick editor for one camp day (8 Dec 2026). Needs $bk (booking with price/owed), $bkBack. Optional $bkLunch, $bkHead. */
$bkId = (int) $bk['id'];
$bkOv = isset($bk['price_override']) && $bk['price_override'] !== null && $bk['price_override'] !== '';
$bkR = camp_rates();
$bkPaid = (float) $bk['paid'];
$bkPrice = (float) ($bk['price'] ?? 0);
$bkOwed = (float) ($bk['owed'] ?? max(0, $bkPrice - $bkPaid));
$bkHid = csrf_field() . '<input type="hidden" name="back" value="' . e($bkBack) . '">';
?>
<div class="cc-bk">
  <?php if (!empty($bkHead)): ?><div class="cc-bk-head"><b><?= e((string) ($bk['first_name'] ?? '')) ?></b> · <?= fdate($bk['day'], 'D j M') ?></div><?php endif; ?>
  <div class="cc-bk-tools">
    <form method="post" action="/camps/bookings/<?= $bkId ?>/toggle"><?= $bkHid ?><input type="hidden" name="field" value="am"><button class="cc-tog<?= $bk['addon_am'] ? ' on' : '' ?>" title="Early KO 9–10am, +<?= money($bkR['am']) ?>. Tap to <?= $bk['addon_am'] ? 'take off' : 'add' ?>"><?= $bk['addon_am'] ? '&#10003;' : '+' ?> Early KO</button></form>
    <form method="post" action="/camps/bookings/<?= $bkId ?>/toggle"><?= $bkHid ?><input type="hidden" name="field" value="pm"><button class="cc-tog<?= $bk['addon_pm'] ? ' on' : '' ?>" title="Extra Time to 5pm, +<?= money($bkR['pm']) ?>. Tap to <?= $bk['addon_pm'] ? 'take off' : 'add' ?>"><?= $bk['addon_pm'] ? '&#10003;' : '+' ?> Extra Time</button></form>
    <?php if (!empty($bkLunch)): ?><form method="post" action="/camps/bookings/<?= $bkId ?>/toggle"><?= $bkHid ?><input type="hidden" name="field" value="lunch"><button class="cc-tog<?= !empty($bk['had_lunch']) ? ' on' : '' ?>" title="Had lunch"><?= !empty($bk['had_lunch']) ? '&#10003;' : '+' ?> Lunch</button></form><?php endif; ?>
    <details class="cc-icowrap"><summary class="cc-ico<?= $bkOv || !empty($bk['free_gift']) ? ' on' : '' ?>" title="Change the price" aria-label="Change the price">&pound;</summary>
      <div class="cc-pop">
        <form method="post" action="/camps/bookings/<?= $bkId ?>/price" class="cc-form"><?= $bkHid ?>
          <b><?= e((string) ($bk['first_name'] ?? '')) ?> · <?= fdate($bk['day'], 'D j M') ?>: <?= money($bkPrice) ?></b>
          <label>New price for the day (£)<input name="amount" inputmode="decimal" required value="<?= $bkOv ? e(number_format((float) $bk['price_override'], 2, '.', '')) : '' ?>" placeholder="<?= e(number_format($bkPrice, 2, '.', '')) ?>"></label>
          <label>Reason<select name="reason" required><option value="">Choose…</option><?php foreach (CAMP_PRICE_REASONS as $rs): ?><option <?= ($bk['price_reason'] ?? '') === $rs ? 'selected' : '' ?>><?= e($rs) ?></option><?php endforeach; ?></select></label>
          <label>Note<input name="note" maxlength="255" value="<?= e((string) ($bk['price_note'] ?? '')) ?>" placeholder="optional (needed for Other)"></label>
          <button class="cc-btn small primary">Save price</button>
        </form>
        <div class="cc-form cc-row">
          <?php if ($bkOv): ?><form method="post" action="/camps/bookings/<?= $bkId ?>/price"><?= $bkHid ?><input type="hidden" name="clear" value="1"><button class="cc-btn small ghost">Back to normal price</button></form><?php endif; ?>
          <form method="post" action="/camps/bookings/<?= $bkId ?>/toggle"><?= $bkHid ?><input type="hidden" name="field" value="free"><button class="cc-btn small ghost"><?= !empty($bk['free_gift']) ? 'Not a free day' : 'Make it a free day' ?></button></form>
        </div>
      </div>
    </details>
    <details class="cc-icowrap"><summary class="cc-ico danger" title="Cancel this day" aria-label="Cancel this day">&times;</summary>
      <div class="cc-pop">
        <form method="post" action="/camps/bookings/<?= $bkId ?>/cancel" class="cc-form"><?= $bkHid ?>
          <b>Cancel <?= e((string) ($bk['first_name'] ?? '')) ?> on <?= fdate($bk['day'], 'D j M') ?>?</b>
          <input name="note" placeholder="Why cancelled?" maxlength="200" aria-label="Why cancelled?">
          <label>Cancellation charge (&pound;)<input name="charge" value="0" inputmode="decimal"></label>
          <?php if ($bkPaid > 0): ?><label class="cc-check"><input type="checkbox" name="to_credit" value="1" checked> Put the <?= money($bkPaid) ?> paid (less any charge) on their account</label><?php endif; ?>
          <button class="cc-btn small danger">Cancel this day</button>
        </form>
      </div>
    </details>
  </div>
  <div class="cc-bk-money"><b><?= money($bkPrice) ?></b><?php if ($bkOv): ?> <span class="cc-bk-why"><?= e((string) $bk['price_reason']) ?><?= !empty($bk['price_note']) ? ': ' . e((string) $bk['price_note']) : '' ?></span><?php elseif (!empty($bk['free_gift'])): ?> <span class="cc-bk-why">Free day</span><?php endif; ?>
    <?php if ($bkOwed > 0.004): ?><span class="owes"><?= money($bkOwed) ?> to pay</span><?= $bkPaid > 0 ? ' <span class="muted">' . money($bkPaid) . ' paid</span>' : '' ?>
    <?php elseif ($bkPaid > 0): ?><span class="paid">&#10003; Paid<?= !empty($bk['pay_method']) ? ' · ' . e((string) $bk['pay_method']) : '' ?></span><?php endif; ?></div>
</div>
VIEWX);
  $created[]=$part;
  // 3. route
  $r="$A/routes.php"; $rt=file_get_contents($r); $bk($r); file_put_contents($r, rtrim($rt)."\n\$router->post('/camps/bookings/{id}/toggle', 'camps_booking_toggle'); // one-tap Early KO / Extra Time / lunch / free day (controllers/campedit.php)\n");
  // 4. register controller: full booking rows for the week strip
  $rep("$A/controllers/camps.php", "        foreach (Db::all('SELECT child_id, day FROM camp_bookings WHERE cancelled = 0 AND day BETWEEN ? AND ? AND child_id IN (' . implode(',', \$kidIds) . ')', [\$week[0], \$week[4]]) as \$wb) {\n            \$weekBooked[(int) \$wb['child_id']][\$wb['day']] = true;\n        }",
    "        foreach (Db::all('SELECT b.*, c.first_name, c.camp_member FROM camp_bookings b LEFT JOIN children c ON c.id = b.child_id WHERE b.cancelled = 0 AND b.day BETWEEN ? AND ? AND b.child_id IN (' . implode(',', \$kidIds) . ')', [\$week[0], \$week[4]]) as \$wb) {\n            \$weekBooked[(int) \$wb['child_id']][\$wb['day']] = true;\n            \$weekBk[(int) \$wb['child_id']][\$wb['day']] = function_exists('camp_bk_prep') ? camp_bk_prep(\$wb) : \$wb; // 8 Dec 2026: tap a day on the strip to edit it\n        }");
  $rep("$A/controllers/camps.php", "    \$weekBooked = [];\n    \$kidIds", "    \$weekBooked = [];\n    \$weekBk = [];\n    \$kidIds");
  $rep("$A/controllers/camps.php", "'week', 'weekClosed', 'weekBooked') + ['title' => 'Camp register · '", "'week', 'weekClosed', 'weekBooked', 'weekBk') + ['title' => 'Camp register · '");
  // 5. register view
  $v="$A/views/camps/register.php";
  $cut($v, "<?php foreach (\$week as \$d): ?><span class=\"wk ", "</span><?php endforeach; ?>", <<<'VX'
<?php foreach ($week as $d): $wbk = $weekBk[(int) $r['child_id']][$d] ?? null; $wl = substr(fdate($d, 'D'), 0, 2); ?><?php if ($wbk): ?><details class="cc-wkd"><summary class="wk on<?= $d === $day ? ' here' : '' ?><?= $wbk['owed'] > 0.004 ? ' owes' : '' ?>" title="<?= fdate($d, 'D j M') ?>: booked<?= $wbk['owed'] > 0.004 ? ', ' . money($wbk['owed']) . ' to pay' : '' ?>. Tap to change"><?= $wl ?></summary><div class="cc-pop"><div class="cc-form"><?php $bk = $wbk; $bkBack = $back . '#b' . $r['id']; $bkLunch = false; $bkHead = true; require __DIR__ . '/_bk.php'; ?></div></div></details><?php elseif (!isset($weekClosed[$d]) && $d >= date('Y-m-d')): ?><form method="post" action="/camps/bookings/<?= (int) $r['id'] ?>/add-days" class="cc-wkadd"><?= $hid($r) ?><input type="hidden" name="day[]" value="<?= e($d) ?>"><button class="wk add" title="Book <?= fdate($d, 'D j M') ?>" data-confirm="Book <?= e($r['first_name']) ?> on <?= fdate($d, 'D j M') ?>?"><?= $wl ?></button></form><?php else: ?><span class="wk <?= isset($weekClosed[$d]) ? 'shut' : '' ?>" title="<?= fdate($d, 'D j M') ?><?= isset($weekClosed[$d]) ? ': closed' : '' ?>"><?= $wl ?></span><?php endif; ?><?php endforeach; ?>
VX
  );
  // the strip end mark itself must go too: remove the duplicate "</span><?php endforeach; ?>" left after cut
  $t=file_get_contents($v); $dup="<?php endforeach; ?>\n</span><?php endforeach; ?>"; 
  $t=str_replace("<?php endif; ?><?php endforeach; ?>\n</span><?php endforeach; ?>", "<?php endif; ?><?php endforeach; ?>", $t, $nn); if($nn!==1) throw new RuntimeException('strip tail x'.$nn); file_put_contents($v,$t);
  $cut($v, "          <?php if (defined('CAMP_PRICE_REASONS')): ?>", "    </div>\n  </div>\n<?php endforeach; ?>", <<<'VX'
        </div>
      <?php endif; ?>
      <?php if (!$r['cancelled']): $bk = $r; $bkBack = $back . '#b' . $r['id']; $bkLunch = true; $bkHead = false; require __DIR__ . '/_bk.php'; endif; ?>

VX
  );
  // 6. camp account: Days booked table
  $f="$A/views/camps/family.php";
  $rep($f, "<thead><tr><th>Day</th><th>Child</th><th>Extras</th><th class=\"num\">Price</th><th class=\"num\">Paid</th><th></th></tr></thead>", "<thead><tr><th>Day</th><th>Child</th><th>Booking · price · paid <span class=\"muted small\">(tap to change)</span></th></tr></thead>");
  $cut($f, "        <td class=\"small\"><?= \$b['addon_am'] ? 'Early KO ' : '' ?>", "      </tr>\n    <?php endforeach; ?>", <<<'VX'
        <td id="b<?= (int) $b['id'] ?>"><?php $acBack = '/families/' . (int) $family['id'] . '/camps' . ($backDay !== '' ? '?day=' . $backDay : ''); ?>
          <?php if ($b['cancelled']): ?><span class="cc-chip cancelled">Cancelled</span>
            <form method="post" action="/camps/bookings/<?= (int) $b['id'] ?>/cancel" class="cc-inline"><?= csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="back" value="<?= e($acBack . '#b' . $b['id']) ?>"><button class="cc-btn small ghost">Put back</button></form>
          <?php else: $bk = $b; $bkBack = $acBack . '#b' . $b['id']; $bkLunch = false; $bkHead = false; require APP_ROOT . '/views/camps/_bk.php'; ?>
            <?= !empty($b['full_week']) ? '<span class="cc-chip member">Full week</span> ' : '' ?><?= !empty($b['member']) ? '<span class="cc-chip member">Member</span> ' : '' ?><?= $b['arrived_at'] ? '<span class="cc-chip arrived">Attended</span>' : ($b['absent'] ? '<span class="cc-chip">Absent</span>' : '') ?>
          <?php endif; ?></td>

VX
  );
  $rep($f, "<?php if (!\$bookings): ?><tr><td colspan=\"6\"", "<?php if (!\$bookings): ?><tr><td colspan=\"3\"");
  // 7. family page summary: coming-up days link straight to that day on the camp account
  $c="$A/views/families/_camps.php";
  $rep($c, "\$nextDays = Db::all('SELECT b.day, c.first_name FROM", "\$nextDays = Db::all('SELECT b.id, b.day, c.first_name FROM");
  $rep($c, "Coming up: <?= implode(', ', array_map(fn(\$d) => e(\$d['first_name']) . ' ' . fdate(\$d['day'], 'D j M'), \$nextDays)) ?>", "Coming up (tap to change): <?= implode(', ', array_map(fn(\$d) => '<a href=\"/families/' . (int) \$family['id'] . '/camps#b' . (int) \$d['id'] . '\">' . e(\$d['first_name']) . ' ' . fdate(\$d['day'], 'D j M') . '</a>', \$nextDays)) ?>");
  // 8. CSS
  $css="$PUB/camp.css"; $cs=file_get_contents($css);
  if(!str_contains($cs,'.cc-bk ')) { $bk($css); file_put_contents($css, $cs."\n/* Quick camp-day editor (8 Dec 2026): views/camps/_bk.php */\n.cc .cc-bk { display: grid; gap: 4px; min-width: 0; }\n.cc .cc-bk-head { font-size: 13px; }\n.cc .cc-bk-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }\n.cc .cc-bk-tools form { margin: 0; }\n.cc .cc-tog { min-height: 32px; padding: 0 10px; border-radius: var(--cc-radius-pill); border: 2px solid var(--cc-line); background: var(--cc-raised); color: var(--cc-ink-muted); font: 800 12.5px/1 var(--cc-font-body); cursor: pointer; white-space: nowrap; }\n.cc .cc-tog:hover { border-color: var(--cc-ink-muted); color: var(--cc-ink); }\n.cc .cc-tog.on { background: var(--cc-sky-soft); border-color: var(--cc-sky-ink); color: var(--cc-sky-ink); }\n.cc .cc-icowrap { position: relative; }\n.cc .cc-icowrap summary { list-style: none; }\n.cc .cc-icowrap summary::-webkit-details-marker { display: none; }\n.cc .cc-ico { display: inline-grid; place-items: center; width: 32px; height: 32px; border-radius: 50%; border: 2px solid var(--cc-line); background: var(--cc-raised); color: var(--cc-ink); font: 800 16px/1 var(--cc-font-body); cursor: pointer; }\n.cc .cc-ico:hover { border-color: var(--cc-ink-muted); }\n.cc .cc-ico.on { background: var(--cc-sun-soft); border-color: var(--cc-sun-ink); color: var(--cc-sun-ink); }\n.cc .cc-ico.danger { color: var(--cc-red); font-size: 20px; }\n.cc .cc-icowrap .cc-pop { left: 0; right: auto; }\n.cc .cc-bk-money { font-size: 13px; color: var(--cc-ink-muted); display: flex; flex-wrap: wrap; gap: 6px; align-items: baseline; }\n.cc .cc-bk-money b { color: var(--cc-ink); font-size: 14px; }\n.cc .cc-bk-money .owes { color: var(--cc-red); font-weight: 800; }\n.cc .cc-bk-money .paid { color: var(--cc-sky-ink); font-weight: 800; }\n.cc .cc-bk-why { background: var(--cc-sun-soft); color: var(--cc-sun-ink); border-radius: var(--cc-radius-pill); padding: 1px 8px; font-weight: 800; font-size: 12px; }\n.cc .cc-row { display: flex; flex-wrap: wrap; gap: 6px; }\n.cc .cc-row form, .cc .cc-inline { display: inline; margin: 0; }\n.cc .cc-wkd { position: relative; display: inline-block; }\n.cc .cc-wkd summary { list-style: none; cursor: pointer; }\n.cc .cc-wkd summary::-webkit-details-marker { display: none; }\n.cc .cc-week .wk.owes { box-shadow: 0 0 0 2px var(--cc-sun) inset; }\n.cc .cc-week .wk.add { cursor: pointer; border-style: dashed; }\n.cc .cc-week .wk.add:hover { border-color: var(--cc-red); color: var(--cc-red); }\n.cc .cc-wkadd { display: inline; margin: 0; }\n.cc .cc-wkd .cc-pop { left: 0; right: auto; }\n.cc .cc-reg .act { display: grid; gap: 6px; justify-items: end; }\n@media (max-width: 520px) { .cc .cc-reg .act { justify-items: start; } }\n"); }
  // lint
  foreach (array_merge($created, array_keys($backups)) as $ff){ if(!str_ends_with($ff,'.php')) continue; $o=[];$cc=0; exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($ff).' 2>&1',$o,$cc); if($cc!==0) throw new RuntimeException('lint '.implode(' ',$o)); }
  $sm="$A/storage/campui_smoke.php";
  file_put_contents($sm, <<<'SMK'
<?php
$_SERVER['REMOTE_ADDR']='127.0.0.1';
require '/home/catalans/ops_app/bootstrap.php'; $_SESSION=['user_id'=>1];
foreach (glob(APP_ROOT.'/controllers/*.php') as $cf) require_once $cf;
set_error_handler(function($no,$str,$file,$line){ if(!(error_reporting()&$no)) return false; throw new ErrorException("$str @ ".basename($file).":$line"); });
$out=[];
try {
  $day=Db::value("SELECT day FROM camp_bookings WHERE cancelled=0 AND day>=CURDATE() GROUP BY day ORDER BY COUNT(*) DESC LIMIT 1");
  $_GET=['day'=>$day]; $_SERVER['REQUEST_URI']='/camps/register?day='.$day;
  ob_start(); camps_register(); $h=ob_get_clean();
  $out['reg']=['day'=>$day,'editors'=>substr_count($h,'class="cc-bk"'),'strip'=>substr_count($h,'class="cc-wkd"'),'add'=>substr_count($h,'class="wk add"'),'pay'=>substr_count($h,'Take payment')];
  $fid=(int)Db::value("SELECT family_id FROM camp_bookings WHERE day=? AND cancelled=0 AND family_id IS NOT NULL LIMIT 1",[$day]);
  $_GET=[]; $_SERVER['REQUEST_URI']="/families/$fid/camps";
  ob_start(); families_camps($fid); $h2=ob_get_clean();
  $out['acct']=['fid'=>$fid,'editors'=>substr_count($h2,'class="cc-bk"')];
  $_SERVER['REQUEST_URI']="/families/$fid"; $family=Db::one('SELECT * FROM families WHERE id=?',[$fid]);
  ob_start(); require APP_ROOT.'/views/families/_camps.php'; $h3=ob_get_clean(); $out['tab']=str_contains($h3,'tap to change');
  $out['ok']=$out['reg']['editors']>0 && $out['acct']['editors']>0;
} catch (Throwable $e) { $out['ok']=false; $out['err']=$e->getMessage(); }
echo json_encode($out);
SMK);
  $o=[]; exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($sm).' 2>&1',$o);
  $s=json_decode(implode("\n",$o),true); $out['smoke']=$s ?: substr(implode("\n",$o),0,2500);
  if(!$s || empty($s['ok'])) throw new RuntimeException('smoke failed');
  $out['deployed']=true; $out['backups']=count($backups);
} catch (Throwable $e) { foreach($backups as $ff=>$bb) copy($bb,$ff); foreach($created as $ff) @unlink($ff); $out['deployed']=false; $out['err']=$e->getMessage(); }

} catch (Throwable $e) { $out["err"]=$e->getMessage()." @".$e->getFile().":".$e->getLine(); }
$out["echo"]=ob_get_clean();
file_put_contents("/home/catalans/ops_app/storage/campui.json", json_encode($out, JSON_PARTIAL_OUTPUT_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE));
