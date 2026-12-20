/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/panel.js
 *  Description : سكربت لوحات التحكم
 *  Version     : 1.6.5 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
(function () {
  'use strict';

  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var base = ((document.querySelector('meta[name="base-url"]') || {}).content || '').replace(/\/$/, '');
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  /* ---------- القائمة الجانبية ---------- */
  $$('[data-side-open]').forEach(function (b) { b.addEventListener('click', function () { document.body.classList.add('side-open'); }); });
  $$('[data-side-close]').forEach(function (b) { b.addEventListener('click', function () { document.body.classList.remove('side-open'); }); });

  /* ---------- تنبيهات / تأكيدات ---------- */
  $$('[data-flash-close]').forEach(function (b) { b.addEventListener('click', function () { b.parentNode.remove(); }); });
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirm]');
    if (el && !window.confirm(el.getAttribute('data-confirm'))) { e.preventDefault(); e.stopPropagation(); }
  }, true);

  /* ---------- نسخ ---------- */
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = b.getAttribute('data-copy');
      var ok = function () { b.classList.add('on'); setTimeout(function () { b.classList.remove('on'); }, 1500); };
      if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t).then(ok); return; }
      var ta = document.createElement('textarea'); ta.value = t; ta.style.cssText = 'position:fixed;opacity:0';
      document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); ok(); } catch (e) {} ta.remove();
    });
  });

  /* ---------- نوافذ ---------- */
  $$('[data-modal-close]').forEach(function (b) { b.addEventListener('click', function () { var d = b.closest('dialog'); if (d) d.close(); }); });
  $$('dialog').forEach(function (d) { d.addEventListener('click', function (e) { if (e.target === d) d.close(); }); });

  /* ---------- تعديل بيانات صورة ---------- */
  $$('[data-edit-media]').forEach(function (b) {
    b.addEventListener('click', function () {
      var d = JSON.parse(b.getAttribute('data-edit-media'));
      $('#mm-id').value = d.id; $('#mm-title').value = d.title || ''; $('#mm-alt').value = d.alt || '';
      $('#mm-caption').value = d.caption || ''; $('#mm-album').value = d.album || 0;
      $('#media-modal').showModal();
    });
  });

  /* ---------- مصدر الفيديو ---------- */
  var modeRadios = $$('input[name="mode"]');
  if (modeRadios.length) {
    var syncMode = function () {
      var m = (modeRadios.filter(function (r) { return r.checked; })[0] || {}).value || 'url';
      $$('[data-mode]').forEach(function (el) { el.hidden = el.getAttribute('data-mode') !== m; });
    };
    modeRadios.forEach(function (r) { r.addEventListener('change', syncMode); });
    syncMode();
  }

  /* ---------- الرفع ---------- */
  function uploadOne(file, albumId, hooks, asCover) {
    var xhr = new XMLHttpRequest();
    var fd = new FormData();
    fd.append('files[]', file);
    if (albumId) fd.append('album_id', albumId);
    if (asCover) fd.append('cover', '1');
    xhr.open('POST', base + '/api/upload.php');
    xhr.setRequestHeader('X-CSRF-Token', csrf);
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.upload.onprogress = function (e) { if (e.lengthComputable && hooks.progress) hooks.progress(e.loaded / e.total); };
    xhr.onload = function () {
      var r = null;
      try { r = JSON.parse(xhr.responseText); } catch (e) {}
      if (r && r.ok) hooks.done(r.items[0]);
      else hooks.fail((r && (r.error || (r.errors && r.errors[0]))) || (xhr.status === 413 ? 'الملف أكبر من حد السيرفر.' : 'فشل الرفع (' + xhr.status + ').'));
    };
    xhr.onerror = function () { hooks.fail('تعذّر الاتصال بالسيرفر.'); };
    xhr.send(fd);
  }

  function runUploads(files, albumId, listEl, onEach, onAll, asCover) {
    var pending = files.length, okCount = 0;
    files.forEach(function (f) {
      var li = document.createElement('li');
      var name = document.createElement('span'); name.textContent = f.name;
      var prog = document.createElement('span'); prog.className = 'prog'; prog.innerHTML = '<i></i>';
      var st = document.createElement('span'); st.textContent = '0%';
      li.appendChild(name); li.appendChild(prog); li.appendChild(st);
      if (listEl) listEl.appendChild(li);
      uploadOne(f, albumId, {
        progress: function (p) { prog.firstChild.style.width = Math.round(p * 100) + '%'; st.textContent = Math.round(p * 100) + '%'; },
        done: function (item) { li.className = 'ok'; st.textContent = 'تم ✓'; prog.remove(); okCount++; if (onEach) onEach(item); if (!--pending && onAll) onAll(okCount); },
        fail: function (msg) { li.className = 'err'; st.textContent = msg; prog.remove(); if (!--pending && onAll) onAll(okCount); }
      }, asCover);
    });
  }

  var dz = $('#dropzone');
  if (dz) {
    var input = $('#dz-input'), list = $('#dz-list');
    var handle = function (fl) {
      var files = Array.prototype.slice.call(fl).filter(function (f) { return /^image\//.test(f.type) || /\.(jpe?g|png|gif|webp)$/i.test(f.name); });
      if (!files.length) return;
      runUploads(files, $('#dz-album').value, list, null, function (n) { if (n) setTimeout(function () { location.reload(); }, 900); });
    };
    dz.addEventListener('click', function () { input.click(); });
    input.addEventListener('change', function () { handle(input.files); input.value = ''; });
    ['dragenter', 'dragover'].forEach(function (ev) { dz.addEventListener(ev, function (e) { e.preventDefault(); dz.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { dz.addEventListener(ev, function (e) { e.preventDefault(); dz.classList.remove('is-over'); }); });
    dz.addEventListener('drop', function (e) { handle(e.dataTransfer.files); });
  }

  /* ---------- منتقي الصور ---------- */
  var picker = null;
  function openPicker(onPick, asCover) {
    if (!picker) buildPicker();
    picker.cover = !!asCover;
    picker.cb = onPick; picker.page = 1; picker.q = '';
    picker.search.value = '';
    picker.showTab('lib');
    picker.load();
    picker.dlg.showModal();
  }
  function buildPicker() {
    var dlg = document.createElement('dialog');
    dlg.className = 'modal pk';
    dlg.innerHTML =
      '<div class="modal-body">' +
      '<div class="modal-head"><h3>اختيار صورة</h3><button type="button" class="ib" data-x aria-label="إغلاق">&times;</button></div>' +
      '<div class="pk-tabs"><button type="button" data-t="lib" class="on">المكتبة</button><button type="button" data-t="up">رفع صور جديدة</button></div>' +
      '<div data-p="lib"><input class="in pk-search" type="search" placeholder="ابحث في المكتبة..."><div class="pk-grid"></div>' +
      '<div class="pk-foot"><span data-info></span><span><button type="button" class="btn btn-ghost" data-prev>السابق</button> <button type="button" class="btn btn-ghost" data-next>التالي</button></span></div></div>' +
      '<div data-p="up" hidden><div class="dropzone" data-dz><b>اسحب الصور هنا أو اضغط للاختيار</b><small>تُضاف للمكتبة ثم تُختار تلقائياً</small><input type="file" accept="image/*" multiple hidden></div><ul class="dz-list"></ul></div>' +
      '</div>';
    document.body.appendChild(dlg);
    var grid = $('.pk-grid', dlg), info = $('[data-info]', dlg);
    picker = { dlg: dlg, cb: null, page: 1, pages: 1, q: '', search: $('.pk-search', dlg) };

    picker.showTab = function (t) {
      $$('[data-t]', dlg).forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-t') === t); });
      $$('[data-p]', dlg).forEach(function (p) { p.hidden = p.getAttribute('data-p') !== t; });
    };
    picker.choose = function (it) { var cb = picker.cb; dlg.close(); if (cb) cb(it); };
    picker.load = function () {
      grid.innerHTML = '<p class="muted-center" style="grid-column:1/-1">جارٍ التحميل...</p>';
      fetch(base + '/api/media.php?page=' + picker.page + '&q=' + encodeURIComponent(picker.q), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (r) {
          picker.pages = r.pages || 1; picker.page = r.page || 1;
          grid.innerHTML = '';
          if (!r.items || !r.items.length) { grid.innerHTML = '<p class="muted-center" style="grid-column:1/-1">لا توجد صور. ارفع صوراً من تبويب الرفع.</p>'; }
          (r.items || []).forEach(function (it) {
            var b = document.createElement('button'); b.type = 'button'; b.className = 'pk-item'; b.title = it.title;
            var im = document.createElement('img'); im.src = it.thumb; im.alt = it.title; im.loading = 'lazy'; b.appendChild(im);
            b.addEventListener('click', function () { picker.choose(it); });
            grid.appendChild(b);
          });
          info.textContent = r.total + ' صورة — صفحة ' + picker.page + ' من ' + picker.pages;
        }).catch(function () { grid.innerHTML = '<p class="muted-center" style="grid-column:1/-1">تعذّر تحميل المكتبة.</p>'; });
    };
    $('[data-x]', dlg).addEventListener('click', function () { dlg.close(); });
    $('[data-prev]', dlg).addEventListener('click', function () { if (picker.page > 1) { picker.page--; picker.load(); } });
    $('[data-next]', dlg).addEventListener('click', function () { if (picker.page < picker.pages) { picker.page++; picker.load(); } });
    $$('[data-t]', dlg).forEach(function (b) { b.addEventListener('click', function () { picker.showTab(b.getAttribute('data-t')); }); });
    var t;
    picker.search.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { picker.q = picker.search.value.trim(); picker.page = 1; picker.load(); }, 300); });

    var zone = $('[data-dz]', dlg), fin = $('input', zone), ul = $('.dz-list', dlg);
    var handle = function (fl) {
      var files = Array.prototype.slice.call(fl).filter(function (f) { return /^image\//.test(f.type); });
      if (!files.length) return;
      var first = null;
      runUploads(files, 0, ul, function (item) { if (!first) first = item; }, function () { if (first) setTimeout(function () { ul.innerHTML = ''; picker.choose(first); }, 400); }, picker.cover);
    };
    zone.addEventListener('click', function () { fin.click(); });
    fin.addEventListener('change', function () { handle(fin.files); fin.value = ''; });
    ['dragenter', 'dragover'].forEach(function (ev) { zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.remove('is-over'); }); });
    zone.addEventListener('drop', function (e) { handle(e.dataTransfer.files); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
  }

  /* ---------- صورة الغلاف ---------- */
  var pickBtn = $('[data-pick-cover]');
  if (pickBtn) {
    var cid = $('#cover_id'), box = $('#cover-box'), clr = $('[data-clear-cover]');
    pickBtn.addEventListener('click', function () {
      openPicker(function (it) {
        cid.value = it.id;
        box.innerHTML = '';
        var im = document.createElement('img'); im.src = it.thumb; im.alt = ''; box.appendChild(im);
        clr.hidden = false; markDirty();
      }, true);
    });
    clr.addEventListener('click', function () {
      cid.value = 0; box.innerHTML = '<span>لم تُحدد صورة</span>'; clr.hidden = true; markDirty();
    });
  }

  /* ---------- المحرر النصي ---------- */
  var dirty = false;
  function markDirty() { dirty = true; }
  var form = $('#news-form');
  if (form) {
    form.addEventListener('input', markDirty);
    form.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  }

  $$('textarea[data-editor]').forEach(function (ta) {
    var wrap = document.createElement('div'); wrap.className = 'ed';
    var bar = document.createElement('div'); bar.className = 'ed-bar';
    var area = document.createElement('div'); area.className = 'ed-area'; area.contentEditable = 'true';
    area.setAttribute('data-ph', 'ابدأ كتابة الخبر هنا...'); area.setAttribute('dir', 'rtl'); area.setAttribute('role', 'textbox'); area.setAttribute('aria-multiline', 'true');
    area.innerHTML = ta.value || '';
    try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) {}

    var saved = null;
    function saveSel() { var s = getSelection(); if (s.rangeCount && area.contains(s.anchorNode)) saved = s.getRangeAt(0).cloneRange(); }
    function restoreSel() { if (saved) { var s = getSelection(); s.removeAllRanges(); s.addRange(saved); } else { area.focus(); } }
    ['keyup', 'mouseup', 'blur'].forEach(function (ev) { area.addEventListener(ev, saveSel); });

    function cmd(c, v) { area.focus(); restoreSel(); document.execCommand(c, false, v || null); saveSel(); sync(); }
    function block(tag) { cmd('formatBlock', tag); }
    function html(h) { area.focus(); restoreSel(); document.execCommand('insertHTML', false, h); saveSel(); sync(); }
    function esc(s) { return s.replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

    var tools = [
      ['B', 'غامق', function () { cmd('bold'); }, 'b'], ['I', 'مائل', function () { cmd('italic'); }, 'i'], ['U', 'تسطير', function () { cmd('underline'); }, 'u'],
      '|',
      ['عنوان', 'عنوان رئيسي', function () { block('h2'); }], ['فرعي', 'عنوان فرعي', function () { block('h3'); }], ['فقرة', 'فقرة عادية', function () { block('p'); }],
      '|',
      ['❝', 'اقتباس', function () { block('blockquote'); }], ['•', 'قائمة نقطية', function () { cmd('insertUnorderedList'); }], ['1.', 'قائمة رقمية', function () { cmd('insertOrderedList'); }],
      '|',
      ['⇥', 'محاذاة يمين', function () { cmd('justifyRight'); }], ['≡', 'توسيط', function () { cmd('justifyCenter'); }], ['⇤', 'محاذاة يسار', function () { cmd('justifyLeft'); }],
      '|',
      ['رابط', 'إدراج رابط', function () {
        saveSel();
        var u = prompt('أدخل الرابط (https://...)', 'https://'); if (!u) return;
        if (!/^(https?:\/\/|mailto:|\/)/i.test(u)) { alert('الرابط يجب أن يبدأ بـ https://'); return; }
        cmd('createLink', u);
      }],
      ['فك', 'إزالة الرابط', function () { cmd('unlink'); }],
      ['صورة', 'إدراج صورة من المكتبة', function () {
        saveSel();
        openPicker(function (it) { html('<p><img src="' + esc(it.url) + '" alt="' + esc(it.alt || it.title || '') + '"></p>'); });
      }],
      ['فيديو', 'تضمين فيديو يوتيوب', function () {
        saveSel();
        var u = prompt('رابط فيديو يوتيوب:'); if (!u) return;
        var m = u.match(/(?:youtube\.com\/(?:watch\?(?:[^#]*&)?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/);
        if (!m) { alert('رابط يوتيوب غير صالح.'); return; }
        html('<p><iframe src="https://www.youtube-nocookie.com/embed/' + m[1] + '" allowfullscreen></iframe></p>');
      }],
      '|',
      ['✕', 'مسح التنسيق', function () { cmd('removeFormat'); block('p'); }]
    ];
    tools.forEach(function (t) {
      if (t === '|') { var s = document.createElement('span'); s.className = 'ed-sep'; bar.appendChild(s); return; }
      var b = document.createElement('button'); b.type = 'button'; b.textContent = t[0]; b.title = t[1]; b.setAttribute('aria-label', t[1]);
      b.addEventListener('mousedown', function (e) { e.preventDefault(); });
      b.addEventListener('click', t[2]);
      bar.appendChild(b);
    });

    // لصق كنص نظيف
    area.addEventListener('paste', function (e) {
      var cd = e.clipboardData; if (!cd) return;
      e.preventDefault();
      var txt = cd.getData('text/plain') || '';
      var h = txt.split(/\r?\n{1,}/).map(function (p) { return p.trim() ? '<p>' + esc(p.trim()) + '</p>' : ''; }).join('');
      document.execCommand('insertHTML', false, h);
    });
    area.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && !e.shiftKey) {
        var k = e.key.toLowerCase();
        if (k === 'b' || k === 'i' || k === 'u') { e.preventDefault(); cmd({ b: 'bold', i: 'italic', u: 'underline' }[k]); }
      }
    });

    function sync() { ta.value = area.innerHTML; markDirty(); }
    area.addEventListener('input', sync);

    ta.style.display = 'none';
    ta.parentNode.insertBefore(wrap, ta);
    wrap.appendChild(bar); wrap.appendChild(area);
    var f = ta.form;
    if (f) f.addEventListener('submit', function () { ta.value = area.innerHTML; });
    dirty = false;
  });
})();
