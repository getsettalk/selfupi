/* Hosted checkout page behaviour: countdown, status polling, UTR submission. */
(function () {
  'use strict';

  var root = document.getElementById('checkout');
  if (!root) { return; }

  var orderId = root.getAttribute('data-order');
  var pollInterval = parseInt(root.getAttribute('data-poll'), 10) || 3000;
  var embedded = root.getAttribute('data-embedded') === '1';
  var status = root.getAttribute('data-status');

  var views = {
    pending: document.getElementById('view-pending'),
    submitted: document.getElementById('view-submitted'),
    paid: document.getElementById('view-paid'),
    expired: document.getElementById('view-expired')
  };

  var timerEl = document.getElementById('timer');
  var pollTimer = null;
  var finished = status === 'paid' || status === 'expired' || status === 'failed';

  function show(name) {
    Object.keys(views).forEach(function (key) {
      if (views[key]) { views[key].hidden = key !== name; }
    });
  }

  function notifyParent(type) {
    if (!embedded || window.parent === window) { return; }
    try {
      window.parent.postMessage({ type: type, order_id: orderId }, '*');
    } catch (e) { /* ignore */ }
  }

  /* ----------------------------------------------------------- countdown */

  function tickTimer() {
    if (!timerEl) { return; }

    var left = parseInt(timerEl.getAttribute('data-seconds'), 10);
    if (isNaN(left)) { return; }

    if (left <= 0) {
      timerEl.textContent = '00:00';
      return;
    }

    var minutes = Math.floor(left / 60);
    var seconds = left % 60;
    timerEl.textContent = (minutes < 10 ? '0' : '') + minutes + ':' + (seconds < 10 ? '0' : '') + seconds;
    timerEl.classList.toggle('is-urgent', left <= 60);
    timerEl.setAttribute('data-seconds', String(left - 1));
  }

  /* ------------------------------------------------------------- polling */

  function applyStatus(next) {
    if (finished) { return; }

    if (next === 'paid') {
      finished = true;
      show('paid');
      stopPolling();
      // Let the buyer actually see the confirmation before the merchant's
      // page closes the popup out from under them.
      setTimeout(function () { notifyParent('selfupi:paid'); }, 1400);
      return;
    }

    if (next === 'expired' || next === 'failed') {
      finished = true;
      show('expired');
      stopPolling();
      setTimeout(function () { notifyParent('selfupi:expired'); }, 1200);
    }
  }

  function poll() {
    fetch('/pay/' + orderId + '/status', { headers: { Accept: 'application/json' }, cache: 'no-store' })
      .then(function (response) { return response.ok ? response.json() : null; })
      .then(function (data) {
        if (!data || !data.ok) { return; }
        if (typeof data.seconds_left === 'number' && timerEl) {
          timerEl.setAttribute('data-seconds', String(data.seconds_left));
        }
        applyStatus(data.status);
      })
      .catch(function () { /* transient network error — next tick retries */ });
  }

  function startPolling() {
    if (pollTimer || finished) { return; }
    pollTimer = setInterval(poll, pollInterval);
  }

  function stopPolling() {
    if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
  }

  /* ----------------------------------------------------- reference submit */

  var form = document.getElementById('reference-form');

  if (form) {
    form.addEventListener('submit', function (event) {
      event.preventDefault();

      var input = document.getElementById('utr');
      var errorEl = document.getElementById('utr-error');
      var button = document.getElementById('reference-submit');
      var value = (input.value || '').replace(/\s+/g, '').toUpperCase();

      function fail(message) {
        errorEl.textContent = message;
        errorEl.hidden = false;
        input.setAttribute('aria-invalid', 'true');
        button.disabled = false;
        button.textContent = 'Submit reference';
      }

      errorEl.hidden = true;
      input.removeAttribute('aria-invalid');

      if (!/^[A-Z0-9]{8,24}$/.test(value)) {
        fail('Enter the 8–24 character reference exactly as your UPI app shows it.');
        return;
      }

      button.disabled = true;
      button.textContent = 'Submitting…';

      fetch('/pay/' + orderId + '/reference', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ utr: value })
      })
        .then(function (response) { return response.json().then(function (body) { return { ok: response.ok, body: body }; }); })
        .then(function (result) {
          if (!result.ok || !result.body.ok) {
            fail(result.body && result.body.message ? result.body.message : 'Could not submit that reference.');
            return;
          }

          if (result.body.status === 'paid') {
            applyStatus('paid');
            return;
          }

          show('submitted');
          startPolling();
        })
        .catch(function () { fail('Network problem. Please try again.'); });
    });
  }

  /* -------------------------------------------------------------- copying */

  document.addEventListener('click', function (event) {
    var trigger = event.target.closest('[data-copy]');
    if (!trigger) { return; }

    var target = document.querySelector(trigger.getAttribute('data-copy'));
    if (!target) { return; }

    var text = target.textContent.trim();
    var label = trigger.textContent;

    var done = function () {
      trigger.textContent = 'Copied';
      setTimeout(function () { trigger.textContent = label; }, 1500);
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () { window.prompt('Copy this:', text); });
    } else {
      window.prompt('Copy this:', text);
    }
  });

  /* The generic upi:// intent only resolves on a phone, so it is revealed
     there rather than left as a dead link on a desktop.

     `pointer: coarse` is the right signal: `ontouchstart` is also true on
     touch-capable laptops and in headless browsers. Re-checked on resize so
     rotating a phone, or dragging a window, keeps it honest. */
  var openAny = document.getElementById('open-any-upi');

  if (openAny) {
    var coarse = window.matchMedia('(pointer: coarse)');
    var narrow = window.matchMedia('(max-width: 820px)');

    var syncOpenAny = function () {
      openAny.hidden = !(coarse.matches && narrow.matches);
    };

    syncOpenAny();
    window.addEventListener('resize', syncOpenAny);
  }

  var cancelButton = document.getElementById('cancel-button');
  if (cancelButton) {
    cancelButton.addEventListener('click', function () { notifyParent('selfupi:close'); });
  }

  /* ----------------------------------------------------------------- boot */

  if (!finished) {
    tickTimer();
    setInterval(tickTimer, 1000);
    startPolling();

    document.addEventListener('visibilitychange', function () {
      if (document.hidden) { stopPolling(); } else { poll(); startPolling(); }
    });
  } else if (status === 'paid') {
    notifyParent('selfupi:paid');
  }
})();
