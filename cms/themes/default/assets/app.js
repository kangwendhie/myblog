/* MyBlog CMS — interaksi tema default */
(function () {
  'use strict';
  var root = document.documentElement;
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };

  // Mode gelap/terang
  $$('[data-theme-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var next = root.dataset.theme === 'dark' ? 'light' : 'dark';
      root.dataset.theme = next;
      try { localStorage.setItem('mb-theme', next); } catch (e) {}
    });
  });

  // Menu ponsel
  var nav = $('#main-nav'), toggle = $('[data-menu-toggle]');
  if (nav && toggle) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function (e) {
      if (!nav.contains(e.target) && !toggle.contains(e.target)) { nav.classList.remove('is-open'); toggle.setAttribute('aria-expanded', 'false'); }
    });
  }

  // Pencarian overlay
  var overlay = $('[data-search-overlay]');
  function openSearch() { if (!overlay) return; overlay.hidden = false; setTimeout(function () { $('input', overlay).focus(); }, 30); }
  function closeSearch() { if (overlay) overlay.hidden = true; }
  $$('[data-search-open]').forEach(function (b) { b.addEventListener('click', openSearch); });
  $$('[data-search-close]').forEach(function (b) { b.addEventListener('click', closeSearch); });
  if (overlay) overlay.addEventListener('click', function (e) { if (e.target === overlay) closeSearch(); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeSearch();
    if ((e.key === '/' || (e.key === 'k' && (e.metaKey || e.ctrlKey))) && !/input|textarea/i.test(document.activeElement.tagName)) { e.preventDefault(); openSearch(); }
  });

  // Header saat scroll + progres baca + tombol ke atas
  var header = $('.site-header'), bar = $('.read-progress span'), prose = $('.prose');
  function onScroll() {
    var y = window.scrollY;
    if (header) header.classList.toggle('is-scrolled', y > 8);
    if (bar && prose && document.body.classList.contains('tpl-single')) {
      var r = prose.getBoundingClientRect(), total = prose.offsetHeight - window.innerHeight * 0.6;
      var pct = Math.min(100, Math.max(0, (-r.top + window.innerHeight * 0.2) / Math.max(1, total) * 100));
      bar.style.width = pct + '%';
    }
  }
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();
  $$('[data-to-top]').forEach(function (b) { b.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); }); });

  // Salin tautan
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var text = b.getAttribute('data-copy');
      var done = function () { b.setAttribute('title', 'Tersalin!'); b.style.color = 'var(--accent)'; setTimeout(function () { b.style.color = ''; b.setAttribute('title', 'Salin tautan'); }, 1500); };
      if (navigator.clipboard) navigator.clipboard.writeText(text).then(done); else { window.prompt('Salin tautan:', text); }
    });
  });

  // Balas komentar
  var form = $('[data-comment-form]');
  if (form) {
    var parent = $('[data-parent]', form), info = $('[data-replying]', form), who = $('[data-reply-to]', form);
    $$('[data-reply]').forEach(function (b) {
      b.addEventListener('click', function () {
        parent.value = b.getAttribute('data-reply');
        who.textContent = b.getAttribute('data-reply-name');
        info.hidden = false;
        form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(function () { $('textarea', form).focus(); }, 300);
      });
    });
    var cancel = $('[data-cancel-reply]', form);
    if (cancel) cancel.addEventListener('click', function () { parent.value = '0'; info.hidden = true; });
  }
  if (location.hash.indexOf('#comment-') === 0) {
    var target = document.getElementById(location.hash.slice(1));
    if (target) target.classList.add('is-target');
  }

  // Tautan eksternal di konten membuka tab baru
  $$('.prose a[href^="http"]').forEach(function (a) {
    if (a.hostname !== location.hostname) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
  });
})();
