/* MyBlog CMS — skrip panel admin (tanpa dependensi) */
(function () {
  'use strict';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var on = function (el, ev, fn, opt) { if (el) el.addEventListener(ev, fn, opt); };
  var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var slugify = function (s) {
    return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
      .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 180);
  };

  /* ---------- Layout ---------- */
  var sidebar = $('#sidebar'), backdrop = $('.sb-backdrop');
  $$('[data-sb-toggle]').forEach(function (b) { on(b, 'click', function () { sidebar.classList.toggle('is-open'); backdrop.classList.toggle('is-open'); }); });
  on(backdrop, 'click', function () { sidebar.classList.remove('is-open'); backdrop.classList.remove('is-open'); });
  $$('[data-dropdown]').forEach(function (b) {
    on(b, 'click', function (e) { e.stopPropagation(); b.parentNode.classList.toggle('is-open'); });
  });
  on(document, 'click', function () { $$('.user-menu.is-open').forEach(function (m) { m.classList.remove('is-open'); }); });
  $$('[data-admin-theme]').forEach(function (b) {
    on(b, 'click', function () {
      var root = document.documentElement, next = root.dataset.theme === 'dark' ? 'light' : 'dark';
      root.dataset.theme = next; try { localStorage.setItem('mb-admin-theme', next); } catch (e) {}
    });
  });
  $$('[data-autohide]').forEach(function (a) {
    if (a.classList.contains('alert-success')) setTimeout(function () { a.style.opacity = '0'; setTimeout(function () { a.remove(); }, 400); }, 4000);
  });

  /* ---------- Konfirmasi ---------- */
  $$('form[data-confirm]').forEach(function (f) {
    on(f, 'submit', function (e) { if (!window.confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
  });

  /* ---------- Aksi massal ---------- */
  $$('[data-bulk-form]').forEach(function (form) {
    var all = $('[data-check-all]', form);
    on(all, 'change', function () { $$('input[name="ids[]"]', form).forEach(function (c) { c.checked = all.checked; }); });
    $$('[data-single]', form).forEach(function (btn) {
      on(btn, 'click', function (e) {
        var msg = btn.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) { e.preventDefault(); return; }
        $$('input[name="ids[]"]', form).forEach(function (c) { c.checked = c.value === btn.getAttribute('data-single'); });
        var sel = $('select[name="bulk_action"]', form); if (sel) sel.value = btn.value;
      });
    });
    on(form, 'submit', function (e) {
      var sel = $('select[name="bulk_action"]', form), act = e.submitter && e.submitter.value ? e.submitter.value : (sel ? sel.value : '');
      if (act === 'delete' && !(e.submitter && e.submitter.hasAttribute('data-single')) && !window.confirm('Hapus item terpilih secara permanen?')) e.preventDefault();
    });
  });

  /* ---------- Salin ---------- */
  $$('[data-copy-input]').forEach(function (b) {
    on(b, 'click', function () {
      var inp = b.parentNode.querySelector('input'); inp.select();
      (navigator.clipboard ? navigator.clipboard.writeText(inp.value) : Promise.resolve(document.execCommand('copy'))).then(function () {
        b.textContent = 'Tersalin'; setTimeout(function () { b.textContent = 'Salin'; }, 1500);
      });
    });
  });

  /* ---------- Peringatan perubahan belum disimpan ---------- */
  $$('form[data-unsaved]').forEach(function (form) {
    var dirty = false;
    on(form, 'input', function () { dirty = true; });
    on(form, 'change', function () { dirty = true; });
    on(form, 'submit', function () { dirty = false; });
    on(window, 'beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    form._markDirty = function () { dirty = true; };
  });

  /* ---------- API media ---------- */
  function api(url, opts) {
    opts = opts || {};
    opts.headers = Object.assign({ 'X-CSRF-Token': window.MB.csrf, 'Accept': 'application/json' }, opts.headers || {});
    opts.credentials = 'same-origin';
    return fetch(url, opts).then(function (r) { return r.json().catch(function () { throw new Error('Respons server tidak valid (HTTP ' + r.status + ')'); }); });
  }
  function uploadFile(file) {
    var fd = new FormData(); fd.append('file', file); fd.append('_csrf', window.MB.csrf);
    return api(window.MB.api, { method: 'POST', body: fd }).then(function (res) {
      if (!res.ok) throw new Error(res.error || 'Unggah gagal');
      return res.item;
    });
  }

  /* ---------- Modal pemilih media ---------- */
  var modal = $('#media-modal'), modalCb = null, selected = null, searchTimer;
  function loadMedia(q) {
    var grid = $('[data-modal-grid]', modal);
    grid.innerHTML = '<p class="muted">Memuat…</p>';
    api(window.MB.api + '&images=1&q=' + encodeURIComponent(q || '')).then(function (res) {
      grid.innerHTML = '';
      if (!res.items.length) { grid.innerHTML = '<p class="muted">Belum ada gambar. Unggah gambar baru di atas.</p>'; return; }
      res.items.forEach(addTile);
    }).catch(function (err) { grid.innerHTML = '<p class="danger">' + esc(err.message) + '</p>'; });
  }
  function addTile(item, prepend) {
    var grid = $('[data-modal-grid]', modal);
    var b = document.createElement('button');
    b.type = 'button'; b.title = item.name;
    b.innerHTML = '<img src="' + esc(item.thumb) + '" alt="' + esc(item.alt) + '" loading="lazy">';
    b._item = item;
    on(b, 'click', function () { selectTile(b); });
    on(b, 'dblclick', function () { selectTile(b); insertSelected(); });
    if (prepend) grid.insertBefore(b, grid.firstChild); else grid.appendChild(b);
    return b;
  }
  function selectTile(b) {
    $$('.is-selected', modal).forEach(function (x) { x.classList.remove('is-selected'); });
    b.classList.add('is-selected'); selected = b._item;
    $('[data-modal-insert]', modal).disabled = false;
    $('[data-modal-info]', modal).textContent = selected.name + ' · ' + selected.width + '×' + selected.height + ' · ' + selected.size;
  }
  function insertSelected() { if (selected && modalCb) { modalCb(selected); } closeModal(); }
  function openModal(cb) {
    if (!modal) return;
    modalCb = cb; selected = null;
    $('[data-modal-insert]', modal).disabled = true;
    $('[data-modal-info]', modal).textContent = 'Pilih satu gambar';
    modal.hidden = false; loadMedia('');
  }
  function closeModal() { if (modal) modal.hidden = true; modalCb = null; }
  if (modal) {
    $$('[data-modal-close]', modal).forEach(function (b) { on(b, 'click', closeModal); });
    on(modal, 'click', function (e) { if (e.target === modal) closeModal(); });
    on(document, 'keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) closeModal(); });
    on($('[data-modal-insert]', modal), 'click', insertSelected);
    on($('[data-modal-search]', modal), 'input', function (e) { clearTimeout(searchTimer); searchTimer = setTimeout(function () { loadMedia(e.target.value); }, 300); });
    on($('[data-modal-upload]', modal), 'change', function (e) {
      var grid = $('[data-modal-grid]', modal);
      if (grid.querySelector('p')) grid.innerHTML = '';
      Array.prototype.slice.call(e.target.files).forEach(function (file) {
        var ph = document.createElement('div'); ph.className = 'uploading'; ph.textContent = 'Mengunggah…';
        grid.insertBefore(ph, grid.firstChild);
        uploadFile(file).then(function (item) { ph.remove(); var t = addTile(item, true); selectTile(t); })
          .catch(function (err) { ph.textContent = err.message; ph.classList.add('danger'); });
      });
      e.target.value = '';
    });
  }

  /* ---------- Gambar unggulan / logo ---------- */
  $$('[data-featured]').forEach(function (box) {
    var input = $('[data-featured-input]', box), pick = $('[data-featured-pick]', box), rm = $('[data-featured-remove]', box);
    var form = box.closest('form');
    on(pick, 'click', function () {
      openModal(function (item) {
        input.value = item.id; pick.innerHTML = '<img src="' + esc(item.thumb) + '" alt="">'; rm.hidden = false;
        if (form && form._markDirty) form._markDirty();
      });
    });
    on(rm, 'click', function () {
      input.value = '0'; pick.innerHTML = '<span>Pilih gambar</span>'; rm.hidden = true;
      if (form && form._markDirty) form._markDirty();
    });
  });

  /* ---------- Slug otomatis ---------- */
  var titleIn = $('[data-title]'), slugIn = $('[data-slug]');
  if (titleIn && slugIn) {
    var auto = slugIn.hasAttribute('data-auto') && !slugIn.value;
    on(titleIn, 'input', function () { if (auto) { slugIn.value = slugify(titleIn.value); updateSerp(); } });
    on(slugIn, 'input', function () { auto = false; updateSerp(); });
    on(slugIn, 'blur', function () { slugIn.value = slugify(slugIn.value); updateSerp(); });
  }

  /* ---------- SEO ---------- */
  function updateSerp() {
    var t = $('[data-serp-title]'), d = $('[data-serp-desc]'), s = $('[data-serp-slug]');
    if (!t) return;
    var mt = $('input[name="meta_title"]'), md = $('textarea[name="meta_description"]'), ex = $('textarea[name="excerpt"]');
    t.textContent = (mt && mt.value) || (titleIn && titleIn.value) || 'Judul tulisan';
    d.textContent = (md && md.value) || (ex && ex.value) || 'Deskripsi tulisan akan tampil di sini.';
    if (s && slugIn) s.textContent = slugIn.value;
  }
  $$('[data-count]').forEach(function (el) {
    var label = $('[data-count-for="' + el.name + '"]'), max = +el.getAttribute('data-count');
    var upd = function () { if (label) { label.textContent = el.value.length + '/' + max; label.style.color = el.value.length > max ? 'var(--warn)' : ''; } updateSerp(); };
    on(el, 'input', upd); upd();
  });
  on($('textarea[name="excerpt"]'), 'input', updateSerp);
  on(titleIn, 'input', updateSerp);

  /* ---------- Editor visual ---------- */
  $$('[data-editor]').forEach(function (wrap) {
    var area = $('[data-area]', wrap), src = $('[data-source]', wrap), block = $('[data-block]', wrap), wc = $('[data-wordcount]', wrap);
    var form = wrap.closest('form'), sourceMode = false;
    try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) {}

    function sync() { if (!sourceMode) src.value = area.innerHTML.trim() === '<p><br></p>' ? '' : area.innerHTML; }
    function count() {
      var text = (sourceMode ? src.value.replace(/<[^>]+>/g, ' ') : area.innerText) || '';
      var n = text.trim() ? text.trim().split(/\s+/).length : 0;
      wc.textContent = n + ' kata · ±' + Math.max(1, Math.ceil(n / 200)) + ' menit baca';
    }
    function exec(cmd, val) { area.focus(); document.execCommand(cmd, false, val || null); sync(); count(); if (form._markDirty) form._markDirty(); }
    function insertHTML(html) { area.focus(); restore(); document.execCommand('insertHTML', false, html); sync(); count(); }
    var savedRange = null;
    function save() { var s = window.getSelection(); if (s.rangeCount && area.contains(s.anchorNode)) savedRange = s.getRangeAt(0).cloneRange(); }
    function restore() { if (savedRange) { var s = window.getSelection(); s.removeAllRanges(); s.addRange(savedRange); } }
    on(area, 'keyup', save); on(area, 'mouseup', save); on(area, 'blur', save);

    function updateState() {
      $$('[data-cmd]', wrap).forEach(function (b) {
        var c = b.getAttribute('data-cmd');
        if (['bold', 'italic', 'underline', 'strikeThrough', 'insertUnorderedList', 'insertOrderedList'].indexOf(c) > -1) {
          try { b.classList.toggle('is-on', document.queryCommandState(c)); } catch (e) {}
        }
      });
      try {
        var fb = (document.queryCommandValue('formatBlock') || 'p').toLowerCase().replace(/[<>]/g, '');
        if (block && ['p', 'h2', 'h3', 'h4', 'blockquote', 'pre'].indexOf(fb) > -1) block.value = fb;
      } catch (e) {}
    }
    on(document, 'selectionchange', function () { if (document.activeElement === area) updateState(); });

    on(block, 'change', function () { exec('formatBlock', '<' + block.value + '>'); });

    $$('[data-cmd]', wrap).forEach(function (btn) {
      on(btn, 'mousedown', function (e) { e.preventDefault(); save(); });
      on(btn, 'click', function () {
        var c = btn.getAttribute('data-cmd');
        if (c === 'source') {
          sourceMode = !sourceMode;
          if (sourceMode) { sync(); src.hidden = false; area.hidden = true; btn.classList.add('is-on'); src.focus(); }
          else { area.innerHTML = src.value; src.hidden = true; area.hidden = false; btn.classList.remove('is-on'); }
          $$('[data-cmd]:not([data-cmd="source"]), [data-block]', wrap).forEach(function (x) { x.disabled = sourceMode; });
          return;
        }
        if (c === 'link') {
          var url = window.prompt('Masukkan URL tautan:', 'https://');
          if (url && url !== 'https://') {
            if (/^\s*javascript:/i.test(url)) return;
            restore();
            var sel = window.getSelection();
            if (sel && sel.toString()) exec('createLink', url);
            else insertHTML('<a href="' + esc(url) + '">' + esc(url) + '</a>');
          }
          return;
        }
        if (c === 'image') {
          save();
          openModal(function (item) {
            var alt = item.alt || '';
            insertHTML('<figure><img src="' + esc(item.url) + '" alt="' + esc(alt) + '" width="' + item.width + '" height="' + item.height + '" loading="lazy">' +
              (alt ? '<figcaption>' + esc(alt) + '</figcaption>' : '') + '</figure><p><br></p>');
          });
          return;
        }
        if (c === 'embed') {
          var link = window.prompt('Tempel URL video YouTube:');
          if (!link) return;
          var m = link.match(/(?:youtu\.be\/|v=|embed\/|shorts\/)([A-Za-z0-9_-]{11})/);
          if (!m) { alert('URL YouTube tidak dikenali.'); return; }
          insertHTML('<iframe src="https://www.youtube-nocookie.com/embed/' + m[1] + '" title="Video YouTube" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe><p><br></p>');
          return;
        }
        if (c === 'code') {
          restore();
          var s = window.getSelection().toString();
          insertHTML('<code>' + esc(s || 'kode') + '</code>&nbsp;');
          return;
        }
        exec(c);
      });
    });

    on(area, 'keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); save(); $('[data-cmd="link"]', wrap).click(); }
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); sync(); var b = form.querySelector('[data-save-shortcut]'); if (b) b.click(); }
    });
    // Tempel: buang style inline berlebihan dari Word/Google Docs
    on(area, 'paste', function (e) {
      var cd = e.clipboardData; if (!cd) return;
      var html = cd.getData('text/html');
      if (!html) return;
      e.preventDefault();
      var tmp = document.createElement('div'); tmp.innerHTML = html;
      $$('script,style,meta,link,title', tmp).forEach(function (n) { n.remove(); });
      $$('*', tmp).forEach(function (n) {
        Array.prototype.slice.call(n.attributes).forEach(function (a) {
          if (['href', 'src', 'alt'].indexOf(a.name) === -1) n.removeAttribute(a.name);
        });
        if (/^(SPAN|FONT)$/.test(n.tagName)) { while (n.firstChild) n.parentNode.insertBefore(n.firstChild, n); n.remove(); }
      });
      document.execCommand('insertHTML', false, tmp.innerHTML);
      sync();
    });
    // Seret & lepas gambar langsung ke editor
    on(area, 'dragover', function (e) { if (e.dataTransfer && e.dataTransfer.types.indexOf('Files') > -1) e.preventDefault(); });
    on(area, 'drop', function (e) {
      var files = e.dataTransfer && e.dataTransfer.files; if (!files || !files.length) return;
      e.preventDefault();
      Array.prototype.slice.call(files).forEach(function (f) {
        if (!/^image\//.test(f.type)) return;
        uploadFile(f).then(function (item) {
          insertHTML('<figure><img src="' + esc(item.url) + '" alt="' + esc(item.alt) + '" width="' + item.width + '" height="' + item.height + '" loading="lazy"></figure><p><br></p>');
        }).catch(function (err) { alert(err.message); });
      });
    });
    on(area, 'input', function () { sync(); count(); });
    on(src, 'input', count);
    on(form, 'submit', function () { if (sourceMode) { area.innerHTML = src.value; } else { sync(); } });
    count();
  });

  /* ---------- Balas komentar (admin) ---------- */
  $$('[data-reply-toggle]').forEach(function (b) {
    on(b, 'click', function () { var box = $('#reply-' + b.getAttribute('data-reply-toggle')); box.hidden = !box.hidden; if (!box.hidden) $('textarea', box).focus(); });
  });
  $$('[data-reply-send]').forEach(function (b) {
    on(b, 'click', function () {
      var id = b.getAttribute('data-reply-send'), text = $('#reply-' + id + ' textarea').value.trim();
      if (!text) return;
      var f = $('#reply-form'); f.reply_to.value = id; f.reply.value = text; f.submit();
    });
  });

  /* ---------- Dropzone halaman media ---------- */
  var dz = $('[data-dropzone]');
  if (dz) {
    var dzIn = $('[data-dz-input]', dz);
    on(dzIn, 'change', function () { if (dzIn.files.length) { dz.classList.add('is-busy'); dz.submit(); } });
    ['dragenter', 'dragover'].forEach(function (ev) { on(dz, ev, function (e) { e.preventDefault(); dz.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { on(dz, ev, function (e) { e.preventDefault(); dz.classList.remove('is-over'); }); });
    on(dz, 'drop', function (e) { if (e.dataTransfer.files.length) { dzIn.files = e.dataTransfer.files; dz.classList.add('is-busy'); dz.submit(); } });
  }

  /* ---------- Pengaturan: warna ---------- */
  $$('[data-color-sync]').forEach(function (picker) {
    var txt = $('input[name="' + picker.getAttribute('data-color-sync') + '"]');
    var apply = function (v) { document.documentElement.style.setProperty('--accent', v); };
    on(picker, 'input', function () { txt.value = picker.value; apply(picker.value); });
    on(txt, 'input', function () { if (/^#[0-9a-f]{6}$/i.test(txt.value)) { picker.value = txt.value; apply(txt.value); } });
    $$('[data-swatch]').forEach(function (s) {
      on(s, 'click', function () { var v = s.getAttribute('data-swatch'); picker.value = v; txt.value = v; apply(v); txt.dispatchEvent(new Event('input', { bubbles: true })); });
    });
  });

  /* ---------- Pengaturan: menu ---------- */
  var menuEd = $('[data-menu-editor]'), menuIn = $('[data-menu-input]');
  if (menuEd && menuIn) {
    var items = []; try { items = JSON.parse(menuIn.value) || []; } catch (e) {}
    var dragIdx = null;
    var render = function () {
      menuEd.innerHTML = '';
      if (!items.length) menuEd.innerHTML = '<p class="muted">Menu kosong. Tambahkan item.</p>';
      items.forEach(function (it, i) {
        var row = document.createElement('div'); row.className = 'menu-row'; row.draggable = true;
        row.innerHTML = '<span class="handle" title="Seret untuk mengurutkan">⋮⋮</span>' +
          '<input type="text" placeholder="Label" value="' + esc(it.label || '') + '" data-k="label">' +
          '<input type="text" placeholder="URL atau slug" value="' + esc(it.url || '') + '" data-k="url">' +
          '<label class="check"><input type="checkbox" data-k="new_tab"' + (it.new_tab ? ' checked' : '') + '> Tab baru</label>' +
          '<span class="row-btns"><button type="button" class="icon-btn" data-up title="Naik">↑</button><button type="button" class="icon-btn" data-down title="Turun">↓</button><button type="button" class="icon-btn danger" data-del title="Hapus">✕</button></span>';
        $$('[data-k]', row).forEach(function (inp) {
          on(inp, 'input', function () { it[inp.getAttribute('data-k')] = inp.type === 'checkbox' ? inp.checked : inp.value; save(); });
          on(inp, 'change', function () { it[inp.getAttribute('data-k')] = inp.type === 'checkbox' ? inp.checked : inp.value; save(); });
        });
        on($('[data-up]', row), 'click', function () { if (i > 0) { items.splice(i - 1, 0, items.splice(i, 1)[0]); save(); render(); } });
        on($('[data-down]', row), 'click', function () { if (i < items.length - 1) { items.splice(i + 1, 0, items.splice(i, 1)[0]); save(); render(); } });
        on($('[data-del]', row), 'click', function () { items.splice(i, 1); save(); render(); });
        on(row, 'dragstart', function () { dragIdx = i; row.classList.add('dragging'); });
        on(row, 'dragend', function () { row.classList.remove('dragging'); });
        on(row, 'dragover', function (e) { e.preventDefault(); });
        on(row, 'drop', function (e) { e.preventDefault(); if (dragIdx !== null && dragIdx !== i) { items.splice(i, 0, items.splice(dragIdx, 1)[0]); save(); render(); } dragIdx = null; });
        menuEd.appendChild(row);
      });
    };
    var save = function () { menuIn.value = JSON.stringify(items); var f = menuIn.form; if (f && f._markDirty) f._markDirty(); };
    on($('[data-menu-add]'), 'click', function () { items.push({ label: '', url: '', new_tab: false }); save(); render(); $$('.menu-row input[data-k="label"]', menuEd).pop().focus(); });
    on($('[data-menu-quick]'), 'change', function (e) {
      var o = e.target.selectedOptions[0]; if (!o || !o.value) return;
      items.push({ label: o.getAttribute('data-label'), url: o.value, new_tab: false }); save(); render(); e.target.value = '';
    });
    render();
  }
})();

/* ---------- Optimalkan gambar lama (Pengaturan → Performa) ---------- */
(function () {
  var btn = document.querySelector('[data-optimize]');
  if (!btn || !window.MB) return;
  var count = document.querySelector('[data-optimize-count]');
  var status = document.querySelector('[data-optimize-status]');
  var total = 0;
  function step() {
    var fd = new FormData();
    fd.append('action', 'optimize');
    fd.append('_csrf', window.MB.csrf);
    fetch(window.MB.api, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.ok) throw new Error(res.error || 'Gagal');
        total += res.done;
        count.textContent = res.remaining;
        status.textContent = total + ' gambar diproses…';
        if (res.remaining > 0 && res.done > 0) { step(); return; }
        status.textContent = 'Selesai: ' + total + ' gambar dioptimalkan.';
        btn.disabled = res.remaining === 0;
      })
      .catch(function (err) { status.textContent = 'Terhenti: ' + err.message; btn.disabled = false; });
  }
  btn.addEventListener('click', function () { btn.disabled = true; status.textContent = 'Memproses…'; step(); });
})();

/* ---------- Pengaturan email: tampilkan kolom SMTP ---------- */
(function () {
  var sel = document.querySelector('[data-mail-driver]');
  var box = document.querySelector('[data-smtp-fields]');
  if (!sel || !box) return;
  var sync = function () { box.hidden = sel.value !== 'smtp'; };
  sel.addEventListener('change', sync);
  var secure = box.querySelector('select[name="smtp_secure"]'), port = box.querySelector('input[name="smtp_port"]');
  if (secure && port) secure.addEventListener('change', function () {
    if (secure.value === 'ssl' && (port.value === '587' || port.value === '25')) port.value = '465';
    if (secure.value === 'tls' && port.value === '465') port.value = '587';
  });
  sync();
})();

/* ---------- Simpan otomatis tulisan ---------- */
(function () {
  var form = document.querySelector('form[data-autosave]');
  if (!form || !window.MB) return;
  var INTERVAL = 30000;
  var url = form.getAttribute('data-autosave');
  var status = form.querySelector('[data-autosave-status]');
  var area = form.querySelector('[data-area]');
  var src = form.querySelector('[data-source]');
  var notice = document.querySelector('[data-autosave-notice]');
  var busy = false, stopped = false, ctrl = null;

  // Isi textarea selalu mengikuti editor visual (lihat sync()).
  function snapshot() { return JSON.stringify([form.title.value, form.content.value, form.excerpt.value]); }
  var last = snapshot();

  function send(fields) {
    var fd = new FormData();
    fd.append('_csrf', window.MB.csrf);
    fd.append('id', form.getAttribute('data-post-id'));
    Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
    ctrl = window.AbortController ? new AbortController() : null;
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' }, signal: ctrl ? ctrl.signal : undefined })
      .then(function (r) { return r.json(); })
      .then(function (res) { if (!res.ok) throw new Error(res.error || ''); return res; });
  }

  function autosave() {
    // Selama pemberitahuan pemulihan belum dijawab, jangan timpa versi lama.
    if (busy || stopped || notice) return;
    var snap = snapshot();
    if (snap === last) return;
    if (!form.title.value.trim() && !form.content.value.replace(/<[^>]*>|&nbsp;|\s/g, '')) return;
    busy = true;
    status.textContent = 'Menyimpan otomatis…';
    send({ type: form.getAttribute('data-post-type'), title: form.title.value, content: form.content.value, excerpt: form.excerpt.value })
      .then(function (res) {
        last = snap;
        status.textContent = 'Tersimpan otomatis ' + res.time;
        if (res.edit_url && !stopped) {
          // Tulisan baru kini punya draf: simpan berikutnya harus memperbaruinya, bukan membuat salinan.
          form.setAttribute('data-post-id', res.id);
          form.setAttribute('action', res.edit_url);
          window.history.replaceState(null, '', res.edit_url);
        }
      })
      .catch(function () { if (!stopped) status.textContent = 'Simpan otomatis gagal. Periksa koneksi atau login Anda.'; })
      .then(function () { busy = false; });
  }
  setInterval(autosave, INTERVAL);
  document.addEventListener('visibilitychange', function () { if (document.hidden) autosave(); });

  form.addEventListener('submit', function (e) {
    if (e.defaultPrevented) return;
    // Draf baru sedang dibuat: tunggu id-nya agar tidak tersimpan ganda.
    if (busy && form.getAttribute('data-post-id') === '0' && !form._waited) {
      e.preventDefault();
      form._waited = true;
      var btn = e.submitter, tries = 0;
      var t = setInterval(function () {
        if (busy && ++tries < 100) return;
        clearInterval(t);
        if (form.requestSubmit) form.requestSubmit(btn || undefined); else if (btn) btn.click(); else form.submit();
      }, 100);
      return;
    }
    stopped = true;
    if (busy && ctrl) ctrl.abort();
  });

  if (notice) {
    notice.querySelector('[data-autosave-restore]').addEventListener('click', function () {
      var d = JSON.parse(notice.querySelector('[data-autosave-data]').textContent);
      form.title.value = d.title;
      form.excerpt.value = d.excerpt;
      src.value = d.content;
      area.innerHTML = d.content;
      ['title', 'excerpt'].forEach(function (n) { form[n].dispatchEvent(new Event('input', { bubbles: true })); });
      if (form._markDirty) form._markDirty();
      last = snapshot();
      notice.remove(); notice = null;
      status.textContent = 'Versi simpan otomatis dipulihkan. Simpan tulisan untuk menerapkannya.';
    });
    notice.querySelector('[data-autosave-discard]').addEventListener('click', function () {
      send({ action: 'discard' }).then(function () { notice.remove(); notice = null; })
        .catch(function () { status.textContent = 'Gagal mengabaikan versi simpan otomatis.'; });
    });
  }
})();

/* ---------- Backup & impor ---------- */
(function () {
  document.querySelectorAll('input[data-max-bytes]').forEach(function (i) {
    i.addEventListener('change', function () {
      var big = i.files[0] && i.files[0].size > Number(i.getAttribute('data-max-bytes'));
      i.setCustomValidity(big ? 'Berkas melebihi batas unggah server.' : '');
      if (big) i.reportValidity();
    });
  });

  var box = document.querySelector('[data-import]');
  var btn = box && box.querySelector('[data-import-run]');
  if (!btn) return;
  var status = box.querySelector('[data-import-status]'), bar = box.querySelector('progress');
  var token = document.querySelector('meta[name=csrf-token]').content;
  var label = { posts: 'Mengimpor tulisan', images: 'Mengunduh gambar', links: 'Merapikan tautan' };
  var running = false, retries = 0;

  function step() {
    var fd = new FormData();
    fd.append('action', 'import-step');
    fd.append('id', box.getAttribute('data-import'));
    fetch(box.getAttribute('data-url'), { method: 'POST', body: fd, headers: { 'X-CSRF-Token': token } })
      .then(function (r) {
        return r.json().catch(function () { throw new Error('Server menjawab HTTP ' + r.status + '.'); });
      })
      .then(function (d) {
        if (!d.ok) { retries = 99; throw new Error(d.error); }
        retries = 0;
        Object.keys(d.stat).forEach(function (k) {
          var el = box.querySelector('[data-st="' + k + '"]');
          if (el) el.textContent = d.stat[k];
        });
        if (d.phase === 'done') { running = false; location.href = location.href.replace('&run=1', ''); return; }
        bar.max = Math.max(1, d.total); bar.value = d.pos;
        status.textContent = label[d.phase] + '… ' + d.pos + ' dari ' + d.total;
        step();
      })
      .catch(function (e) {
        if (++retries <= 3) { setTimeout(step, 3000 * retries); return; }
        running = false; btn.hidden = false;
        status.textContent = 'Terhenti: ' + e.message;
      });
  }
  function run() { if (running) return; running = true; retries = 0; btn.hidden = true; status.textContent = 'Memulai…'; step(); }
  btn.addEventListener('click', run);
  window.addEventListener('beforeunload', function (e) { if (running) e.preventDefault(); });
  if (box.hasAttribute('data-autorun')) run();
})();
