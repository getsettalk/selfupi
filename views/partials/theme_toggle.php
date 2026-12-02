<?php use SelfUpi\Support\Icon; ?>
<button type="button" class="btn btn-ghost btn-icon" id="theme-toggle"
        aria-label="Switch between light and dark appearance" title="Light / dark">
    <span id="theme-glyph-light"><?= Icon::svg('sun', 18) ?></span>
    <span id="theme-glyph-dark" hidden><?= Icon::svg('moon', 18) ?></span>
</button>
<script>
  (function () {
    var button = document.getElementById('theme-toggle');
    if (!button) { return; }

    var lightGlyph = document.getElementById('theme-glyph-light');
    var darkGlyph = document.getElementById('theme-glyph-dark');

    function current() {
      return document.documentElement.getAttribute('data-theme')
        || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    }

    function paint() {
      var dark = current() === 'dark';
      lightGlyph.hidden = dark;
      darkGlyph.hidden = !dark;
    }

    button.addEventListener('click', function () {
      var next = current() === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('selfupi-theme', next); } catch (e) {}
      paint();
    });

    paint();
  })();
</script>
