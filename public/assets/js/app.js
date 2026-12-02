/* Small shared helpers for the dashboard: copy buttons and confirm prompts. */
(function () {
  'use strict';

  document.addEventListener('click', function (event) {
    var copyTrigger = event.target.closest('[data-copy]');

    if (copyTrigger) {
      var target = document.querySelector(copyTrigger.getAttribute('data-copy'));
      if (!target) { return; }

      var text = (target.value !== undefined ? target.value : target.textContent).trim();
      var original = copyTrigger.textContent;

      var done = function () {
        copyTrigger.textContent = 'Copied';
        setTimeout(function () { copyTrigger.textContent = original; }, 1500);
      };

      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done, function () { window.prompt('Copy this:', text); });
      } else {
        window.prompt('Copy this:', text);
      }
      return;
    }

    var confirmTrigger = event.target.closest('[data-confirm]');
    if (confirmTrigger && !window.confirm(confirmTrigger.getAttribute('data-confirm'))) {
      event.preventDefault();
      event.stopPropagation();
    }
  });

  document.addEventListener('click', function (event) {
    var reveal = event.target.closest('[data-reveal]');
    if (!reveal) { return; }

    var target = document.querySelector(reveal.getAttribute('data-reveal'));
    if (!target) { return; }

    var hidden = target.getAttribute('data-hidden') === '1';
    target.textContent = hidden ? target.getAttribute('data-value') : target.getAttribute('data-masked');
    target.setAttribute('data-hidden', hidden ? '0' : '1');
    reveal.textContent = hidden ? 'Hide' : 'Show';
  });
})();
