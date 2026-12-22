<?php $v = fn($f) => @filemtime(($_SERVER['DOCUMENT_ROOT'] ?? '') . $f) ?: 1; $f = flash(); ?>
<!doctype html>
<html lang="en-GB">
<head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#0a0a0a">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Coaching Lab">
<link rel="apple-touch-icon" sizes="180x180" href="/assets/catalan-icon-180.png?v=2">
<link rel="icon" type="image/png" sizes="512x512" href="/assets/catalan-icon-512.png">
<link rel="manifest" href="/manifest.json">
<title><?= function_exists('ops_is_test') && ops_is_test() ? 'TEST · ' : '' ?><?= e($title ?? 'Coaching Lab') ?> · Catalan Coaching Lab</title>
<link rel="stylesheet" href="/assets/coach.css?v=<?= $v('/assets/coach.css') ?>">
<script src="/assets/pitch.js?v=<?= $v('/assets/pitch.js') ?>" defer></script>
<script src="/assets/coach.js?v=<?= $v('/assets/coach.js') ?>" defer></script>
<script src="/assets/coachpush.js?v=<?= $v('/assets/coachpush.js') ?>" defer></script>
</head>
<body class="cl">
<?php if (function_exists('ops_is_test') && ops_is_test()): ?><div class="test-copy-banner" role="status">TEST COPY: practice here freely. Nothing is sent: no emails, texts, coach notifications or card payments. Live Ops is ops.catalansoccer.com</div><?php endif; ?>
<?php if ($f): ?><div class="cl-flash <?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endif; ?><?php if (!empty($coachTab)): ?><nav class="cl-tabs" aria-label="Coach area"><a href="/coach" class="<?= in_array($coachTab, ['sessions', 'technique', 'programmes'], true) ? 'on' : '' ?>" aria-label="Sessions" title="Sessions"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="5" y="4" width="14" height="17" rx="2.5"/><path d="M9 4V2.8h6V4"/><circle cx="12" cy="12.5" r="2.4"/><path d="M5 12.5h4.6M14.4 12.5H19"/></svg><span class="cl-sr">Sessions</span></a><a href="/coach/registers" class="<?= $coachTab === 'registers' ? 'on' : '' ?>" aria-label="Registers" title="Registers"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3.5 6.2l1.6 1.6L8 4.9M3.5 12.2l1.6 1.6L8 10.9M3.5 18.2l1.6 1.6L8 16.9"/><path d="M11.5 6.5h9M11.5 12.5h9M11.5 18.5h9"/></svg><span class="cl-sr">Registers</span></a><a href="/coach/rota" class="<?= in_array($coachTab, ['rota', 'me'], true) ? 'on' : '' ?>" aria-label="Rota" title="Rota"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4M7.5 14h2M11 14h2M14.5 14h2M7.5 17.2h2M11 17.2h2"/></svg><span class="cl-sr">Rota</span></a><?php $dtCoachTab = false; try { $dtCoachTab = function_exists('dtco_settings') && dtco_settings(Db::pdo())['on']; } catch (Throwable $e) { $dtCoachTab = false; } if ($dtCoachTab): ?><a href="/coach/dreamteam" aria-label="Dream Team" title="Dream Team"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="5.5" y="3" width="13" height="18" rx="2.5"/><path d="M12 8.2l1.2 2.5 2.7.4-2 1.9.5 2.7-2.4-1.3-2.4 1.3.5-2.7-2-1.9 2.7-.4z"/></svg><span class="cl-sr">Dream Team</span></a><?php endif; ?><?php if (function_exists('paris_coach_allowed') && paris_coach_allowed()): ?><a href="/coach/paris" class="<?= $coachTab === 'paris' ? 'on' : '' ?>" aria-label="Paris 2027" title="Paris 2027"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 2v3M12 5L6.6 21M12 5l5.4 16M5 21h14M8.6 15h6.8M10.2 10h3.6"/><path d="M9.6 21a2.4 2.4 0 0 1 4.8 0"/></svg><span class="cl-sr">Paris 2027</span></a><?php endif; ?></nav><?php if (in_array($coachTab, ['sessions', 'technique', 'programmes'], true)): ?><nav class="cl-subtabs" aria-label="Sessions"><a href="/coach" class="<?= $coachTab === 'sessions' ? 'on' : '' ?>">Session plans</a><a href="/coach/technique" class="<?= $coachTab === 'technique' ? 'on' : '' ?>">Technique guides</a><a href="/coach/programmes" class="<?= $coachTab === 'programmes' ? 'on' : '' ?>">Programmes</a></nav><?php endif; ?><?php endif; ?>
<?= $content ?>
</body>
</html>
