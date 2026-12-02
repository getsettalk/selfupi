<button type="button" class="btn btn-ghost btn-sm" id="theme-toggle" aria-label="Switch between light and dark mode" title="Light / dark">
    <span aria-hidden="true" id="theme-toggle-glyph">◐</span>
</button>
<script>
  (function () {
    var button = document.getElementById('theme-toggle');
    if (!button) { return; }
    button.addEventListener('click', function () {
      var root = document.documentElement;
      var current = root.getAttribute('data-theme');
      if (!current) {
        current = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
      }
      var next = current === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('selfupi-theme', next); } catch (e) {}
    });
  })();
</script>
