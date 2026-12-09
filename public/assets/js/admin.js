'use strict';
(function () {
  var body = document.body;
  var icon = document.getElementById('themeIcon');

  function applyTheme(dark) {
    body.classList.toggle('dark-theme', dark);
    if (icon) { icon.classList.toggle('fa-sun', dark); icon.classList.toggle('fa-moon', !dark); }
  }
  var saved = null;
  try { saved = localStorage.getItem('admin-theme'); } catch (e) { /* ignore */ }
  applyTheme(saved === 'dark');

  var toggle = document.getElementById('themeToggle');
  if (toggle) {
    toggle.addEventListener('click', function () {
      var dark = !body.classList.contains('dark-theme');
      applyTheme(dark);
      try { localStorage.setItem('admin-theme', dark ? 'dark' : 'light'); } catch (e) { /* ignore */ }
    });
  }

  var sidebarBtn = document.getElementById('sidebarToggle');
  var sidebar = document.getElementById('appSidebar');
  if (sidebarBtn && sidebar) {
    sidebarBtn.addEventListener('click', function () { sidebar.classList.toggle('show'); });
  }

  // <form data-confirm="Delete this?"> and <button data-confirm="...">
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute && e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { e.preventDefault(); }
  });
  document.addEventListener('click', function (e) {
    var t = e.target.closest ? e.target.closest('[data-copy]') : null;
    if (t && navigator.clipboard) {
      navigator.clipboard.writeText(t.getAttribute('data-copy')).then(function () {
        var old = t.innerHTML; t.innerHTML = '<i class="fa-solid fa-check"></i> Copied';
        setTimeout(function () { t.innerHTML = old; }, 1500);
      });
    }
  });

  // Client-side table filter: <input data-filter="#tableId">
  document.querySelectorAll('input[data-filter]').forEach(function (inp) {
    inp.addEventListener('input', function () {
      var q = inp.value.toLowerCase();
      document.querySelectorAll(inp.getAttribute('data-filter') + ' tbody tr').forEach(function (tr) {
        tr.style.display = tr.textContent.toLowerCase().indexOf(q) > -1 ? '' : 'none';
      });
    });
  });
})();
