/* Turn on check-in reminders (web push) on My shifts. Needs #push-card from views/sessioncat/_push.php. */
(function () {
  var card = document.getElementById('push-card');
  if (!card) return;
  var msg = card.querySelector('[data-push-msg]');
  var onBtn = card.querySelector('[data-push-on]');
  var offBtn = card.querySelector('[data-push-off]');
  var testBtn = card.querySelector('[data-push-test]');
  var form = document.getElementById('push-form');
  var key = card.getAttribute('data-key');

  function show(el, yes) { if (el) el.hidden = !yes; }
  function say(t) { if (msg) msg.textContent = t; }
  function b64ToBytes(s) {
    s = s.replace(/-/g, '+').replace(/_/g, '/'); while (s.length % 4) s += '=';
    var raw = atob(s), out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
    return out;
  }
  function post(url, extra) {
    var fd = new URLSearchParams(new FormData(form));
    Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Ops did not answer. Try signing in again.' }; }); });
  }
  function device() {
    var ua = navigator.userAgent;
    if (/iPhone/.test(ua)) return 'iPhone'; if (/iPad/.test(ua)) return 'iPad';
    if (/Android/.test(ua)) return 'Android'; if (/Mac/.test(ua)) return 'Mac'; if (/Windows/.test(ua)) return 'Windows';
    return 'Browser';
  }
  function saveSub(sub) {
    var j = sub.toJSON();
    return post('/coach/me/push', { endpoint: sub.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth, device: device() });
  }
  function onState() {
    show(onBtn, false); show(offBtn, true); show(testBtn, true);
    say("Reminders are on for this phone. We'll nudge you if you haven't checked in.");
  }
  function offState(t) {
    show(onBtn, true); show(offBtn, false); show(testBtn, false);
    say(t || "Get a reminder on this phone when you're on the rota and haven't checked in.");
  }

  var ios = /iPhone|iPad|iPod/.test(navigator.userAgent);
  var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    show(onBtn, false); show(offBtn, false); show(testBtn, false);
    if (ios && !standalone) {
      say('On iPhone: tap the Share button, then "Add to Home Screen". Open Catalan from your home screen, sign in, and come back here to turn reminders on.');
    } else if (ios) {
      say('Your iPhone needs updating (iOS 16.4 or newer) to get reminders.');
    } else {
      say("This browser can't get reminders. Try Chrome on Android, or Safari from the home screen on iPhone.");
    }
    return;
  }

  var regP = navigator.serviceWorker.register('/sw.js', { scope: '/' });
  regP.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
    if (sub && Notification.permission === 'granted') {
      onState();
      saveSub(sub); // keep Ops in sync (e.g. phone signed in as a different coach)
    } else if (Notification.permission === 'denied') {
      offState('Notifications are blocked for Catalan on this phone. Turn them on in your phone\'s Settings > Notifications, then try again.');
    } else {
      offState();
    }
  }).catch(function () { offState(); });

  if (onBtn) onBtn.addEventListener('click', function () {
    onBtn.disabled = true; say('Turning on…');
    regP.then(function (reg) {
      return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64ToBytes(key) });
    }).then(saveSub).then(function (r) {
      onBtn.disabled = false;
      if (r && r.ok) { onState(); } else { offState((r && r.error) || 'Ops could not save that. Try again.'); }
    }).catch(function () {
      onBtn.disabled = false;
      offState(Notification.permission === 'denied'
        ? 'Notifications are blocked for Catalan on this phone. Turn them on in Settings > Notifications, then try again.'
        : 'That didn\'t work. Make sure you allow notifications when your phone asks.');
    });
  });

  if (offBtn) offBtn.addEventListener('click', function () {
    regP.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
      if (!sub) return offState();
      var ep = sub.endpoint;
      return sub.unsubscribe().then(function () { return post('/coach/me/push/off', { endpoint: ep }); }).then(function () { offState('Reminders are off for this phone.'); });
    });
  });

  if (testBtn) testBtn.addEventListener('click', function () {
    testBtn.disabled = true; say('Sending a test…');
    post('/coach/me/push/test', {}).then(function (r) {
      testBtn.disabled = false;
      say(r && r.ok ? 'Test sent. It should pop up in a few seconds.' : 'The test did not go through. Try turning reminders off and on again.');
    });
  });
})();
