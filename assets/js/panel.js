/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/panel.js
 *  Description : سكربت لوحات التحكم
 *  Version     : 1.8.5 (Hooks API 1)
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
  var okEl = null;
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirm]');
    if (!el || el === okEl) return;
    e.preventDefault(); e.stopPropagation();
    var d = document.createElement('dialog'); d.className = 'ask';
    d.innerHTML = '<p></p><form method="dialog"><button class="btn btn-primary" value="ok">تأكيد</button> <button class="btn btn-ghost" value="" autofocus>إلغاء</button></form>';
    d.firstChild.textContent = el.getAttribute('data-confirm');
    d.addEventListener('close', function () {
      if (d.returnValue === 'ok') { okEl = el; el.click(); okEl = null; }
      d.remove();
    });
    document.body.appendChild(d); d.showModal();
  }, true);

  /* قائمة ⋮ */
  document.addEventListener('click', function (e) {
    $$('details.more[open]').forEach(function (m) { if (!m.contains(e.target)) m.open = false; });
  });
  $$('details.more').forEach(function (m) {
    m.addEventListener('toggle', function () {
      if (!m.open) return;
      var r = m.firstElementChild.getBoundingClientRect(), box = m.lastElementChild;
      box.style.left = Math.max(8, Math.min(r.left, innerWidth - box.offsetWidth - 8)) + 'px';
      box.style.top = (r.bottom + box.offsetHeight > innerHeight ? Math.max(8, r.top - box.offsetHeight) : r.bottom + 4) + 'px';
    });
  });
  addEventListener('scroll', function () { $$('details.more[open]').forEach(function (m) { m.open = false; }); }, true);

  /* تبويبات الإعدادات دون إعادة تحميل + شريط حفظ */
  var sf = document.querySelector('form.settings');
  if (sf) {
    var dirty = false, bar = document.createElement('div');
    bar.className = 'save-bar'; bar.hidden = true;
    bar.innerHTML = '<span>لديك تعديلات غير محفوظة</span><button type="button" class="btn btn-gold">حفظ الإعدادات</button>';
    document.body.appendChild(bar);
    bar.lastChild.addEventListener('click', function () { sf.requestSubmit(); });
    var mark = function () { dirty = true; bar.hidden = false; };
    sf.addEventListener('input', mark); sf.addEventListener('change', mark);
    sf.addEventListener('submit', function () { dirty = false; });
    addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    var tabs = $$('.stab');
    tabs.forEach(function (a) {
      a.addEventListener('click', function (e) {
        e.preventDefault();
        var key = new URL(a.href).searchParams.get('tab') || 'general';
        tabs.forEach(function (t) { t.classList.toggle('is-active', t === a); });
        $$('[data-stab]').forEach(function (s) { s.hidden = s.getAttribute('data-stab') !== key; });
        history.replaceState(null, '', a.href);
      });
    });
  }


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

  /* ---------- 1.8.4 ---------- */
  window.__palette = window.__palette || [];
  $$('.side-link').forEach(function (a) { window.__palette.push({ t: a.textContent.trim(), u: a.href, k: 'انتقال' }); });

  /* ترتيب أقسام الرئيسية بالسحب */
  var drag = null;
  $$('input[name^="hs_order"]').forEach(function (inp) {
    var tr = inp.closest('tr'); tr.draggable = true; tr.style.cursor = 'grab';
    tr.addEventListener('dragstart', function (e) { drag = tr; e.dataTransfer.setData('text/plain', ''); });
    tr.addEventListener('dragend', function () { drag = null; });
    tr.addEventListener('dragover', function (e) {
      if (!drag || drag === tr || drag.parentNode !== tr.parentNode) return;
      e.preventDefault();
      var after = e.clientY > tr.getBoundingClientRect().top + tr.offsetHeight / 2;
      tr.parentNode.insertBefore(drag, after ? tr.nextSibling : tr);
      [].forEach.call(tr.parentNode.querySelectorAll('input[name^="hs_order"]'), function (x, i) { x.value = i + 1; });
      inp.dispatchEvent(new Event('input', { bubbles: true }));
    });
  });

  var coverBox = $('#cover-box');
  if (coverBox) {
    var images = function (list) { return [].filter.call(list || [], function (f) { return /^image\//.test(f.type); }); };
    var note = function (msg) { alert(msg); };
    /* سحب صورة الغلاف */
    coverBox.addEventListener('dragover', function (e) { e.preventDefault(); coverBox.classList.add('over'); });
    coverBox.addEventListener('dragleave', function () { coverBox.classList.remove('over'); });
    coverBox.addEventListener('drop', function (e) {
      e.preventDefault(); coverBox.classList.remove('over');
      var f = images(e.dataTransfer.files)[0]; if (!f) return;
      coverBox.textContent = 'جارٍ الرفع…';
      uploadOne(f, null, {
        done: function (item) {
          var img = new Image(); img.src = item.thumb || item.url; coverBox.textContent = ''; coverBox.appendChild(img);
          $('#cover_id').value = item.id; var c = $('[data-clear-cover]'); if (c) c.hidden = false;
        },
        fail: function (msg) { coverBox.textContent = msg; }
      }, true);
    });
    /* لصق الصور في المحرر */
    document.addEventListener('paste', function (e) {
      var area = e.target.closest && e.target.closest('.ed-area'); if (!area) return;
      var files = images(e.clipboardData.files); if (!files.length) return;
      e.preventDefault();
      var sel = getSelection(), range = sel.rangeCount ? sel.getRangeAt(0).cloneRange() : null;
      files.forEach(function (f) {
        uploadOne(f, null, {
          done: function (item) {
            var img = document.createElement('img'); img.src = item.url; img.alt = '';
            if (range && area.contains(range.startContainer)) { range.deleteContents(); range.insertNode(img); range.setStartAfter(img); }
            else area.appendChild(img);
            area.dispatchEvent(new Event('input', { bubbles: true }));
          },
          fail: note
        });
      });
    }, true);
    /* طي البطاقات الثانوية */
    $$('.panel-card').forEach(function (card) {
      var head = card.querySelector('.side-title,.card-head');
      if (!head || !/وسائط|مراجع|سجل|الذكاء/.test(head.textContent)) return;
      card.classList.add('folded'); head.style.cursor = 'pointer'; head.tabIndex = 0;
      var flip = function (e) { if (e.target.closest('button,a,input')) return; card.classList.toggle('folded'); };
      head.addEventListener('click', flip);
      head.addEventListener('keydown', function (e) { if (e.key === 'Enter') flip(e); });
    });
    /* جاهزية النشر */
    var ready = document.createElement('p'); ready.className = 'ready'; ready.setAttribute('role', 'status');
    coverBox.closest('.panel-card').appendChild(ready);
    var check = function () {
      var miss = [], v = function (s) { var el = $(s); return el ? el.value.trim() : ''; };
      if (!+v('#cover_id')) miss.push('صورة الغلاف');
      if (!v('#summary')) miss.push('الملخص');
      if (!v('#tags')) miss.push('الوسوم');
      ready.textContent = miss.length ? 'ينقص الخبر: ' + miss.join('، ') : 'الخبر جاهز للنشر ✓';
    };
    check(); setInterval(check, 1500);
  }

  document.addEventListener('click', function (e) {
    var p = e.target.closest('[data-phone]');
    if (p) {
      var on = p.parentNode.parentNode.classList.toggle('phone');
      p.textContent = on ? 'عرض سطح المكتب' : 'عرض الجوال'; p.setAttribute('aria-pressed', on);
    }
    var badge = e.target.closest('td.t-main .mini-gold, td.t-main .mini-red');
    if (badge) {
      var act = badge.classList.contains('mini-gold') ? 'feature' : 'breaking';
      var i = badge.closest('tr').querySelector('input[name="action"][value="' + act + '"]');
      if (i) i.form.requestSubmit();
    }
  });
  /* تمييز/عاجل دون إعادة تحميل */
  document.addEventListener('submit', function (e) {
    var f = e.target, a = f.querySelector('input[name="action"]');
    if (!a || (a.value !== 'feature' && a.value !== 'breaking') || !f.closest('tr')) return;
    e.preventDefault();
    var gold = a.value === 'feature', cls = gold ? 'mini-gold' : 'mini-red', btn = f.querySelector('button');
    var toast = function (msg) { var t = document.createElement('div'); t.className = 'toast'; t.setAttribute('role', 'status'); t.textContent = msg; document.body.appendChild(t); setTimeout(function () { t.remove(); }, 2000); };
    btn.disabled = true;
    fetch(f.action || location.href, { method: 'POST', body: new FormData(f), credentials: 'same-origin' }).then(function (r) {
      if (!r.ok) throw 0;
      var on = btn.classList.toggle('on'), cell = f.closest('tr').querySelector('td.t-main'), old = cell.querySelector('.' + cls);
      btn.title = gold ? (on ? 'إلغاء التمييز' : 'تمييز') : (on ? 'إلغاء العاجل' : 'جعله عاجلاً');
      if (old) old.remove();
      if (on) { var s = document.createElement('span'); s.className = 'mini ' + cls; s.textContent = gold ? 'مميز' : 'عاجل'; cell.appendChild(s); }
      toast('تم تحديث الخبر');
    }).catch(function () { toast('تعذّر التحديث، أعد المحاولة'); }).then(function () { btn.disabled = false; });
  });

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
  function markDirty() { dirty = true; document.dispatchEvent(new Event('np:dirty')); }
  var form = $('#news-form');
  if (form) {
    form.addEventListener('input', markDirty);
    form.addEventListener('submit', function () { dirty = false; document.dispatchEvent(new Event('np:clean')); });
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

  /* ---------- أدوات المحرر: تركيز، معاينة حية، Slug، مؤشر التغييرات ---------- */
  (function () {
    var tools = $('#editor-tools'), nf = $('#news-form');
    if (!tools || !nf) return;
    var chip = $('#dirty-chip');
    document.addEventListener('np:dirty', function () { if (chip) chip.hidden = false; });
    document.addEventListener('np:clean', function () { if (chip) chip.hidden = true; });
    /* Slug */
    var row = $('#slug-row'), slug = $('#slug'), title = $('#title');
    if (row && slug && title) {
      var locked = row.getAttribute('data-locked') === '1', touched = false;
      var make = function (t) {
        return t.toLowerCase().replace(/[\u064B-\u065F\u0670\u0640]/g, '').replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-+|-+$/g, '').slice(0, 80);
      };
      var paint = function () { slug.readOnly = locked; row.classList.toggle('is-locked', locked); };
      paint();
      title.addEventListener('input', function () { if (!locked && !touched) slug.value = make(title.value); });
      slug.addEventListener('input', function () { touched = true; });
      row.querySelector('[data-slug-lock]').addEventListener('click', function () { locked = !locked; paint(); if (!locked) slug.focus(); });
      row.querySelector('[data-slug-regen]').addEventListener('click', function () { slug.value = make(title.value); touched = false; markDirty(); });
    }
    /* وضع التركيز */
    var KF = 'np_focus_mode';
    var fbar = null;
    var buildBar = function () {
      fbar = document.createElement('div'); fbar.className = 'focus-bar';
      Array.prototype.forEach.call(nf.querySelectorAll('button[name="action"][type="submit"]'), function (ob) {
        var b = document.createElement('button'); b.type = 'button'; b.className = ob.className.replace('btn-block', '').trim();
        b.innerHTML = ob.innerHTML;
        b.addEventListener('click', function () { if (nf.requestSubmit) nf.requestSubmit(ob); else ob.click(); });
        fbar.appendChild(b);
      });
      var x = document.createElement('button'); x.type = 'button'; x.className = 'btn btn-ghost'; x.textContent = 'خروج من التركيز (Esc)';
      x.addEventListener('click', function () { setFocus(false); }); fbar.appendChild(x);
      document.body.appendChild(fbar);
    };
    var setFocus = function (on) {
      if (on && !fbar) buildBar();
      document.body.classList.toggle('focus-mode', on);
      try { localStorage.setItem(KF, on ? '1' : '0'); } catch (e) {}
    };
    try { if (localStorage.getItem(KF) === '1') setFocus(true); } catch (e) {}
    tools.querySelector('[data-ed-focus]').addEventListener('click', function () { setFocus(!document.body.classList.contains('focus-mode')); });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && document.body.classList.contains('focus-mode') && !document.body.classList.contains('pal-open')) setFocus(false);
      if ((e.ctrlKey || e.metaKey) && e.shiftKey && (e.key === 'F' || e.key === 'f' || e.key === 'ب')) { e.preventDefault(); setFocus(!document.body.classList.contains('focus-mode')); }
    });
    /* المعاينة الحية */
    var pane = null, frame = null, timer = null;
    var cssBase = document.querySelector('meta[name="site-assets"]');
    var assetUrl = cssBase ? cssBase.getAttribute('content') : '';
    var render = function () {
      if (!frame) return;
      var bodyHtml = (document.querySelector('.ed-area') || {}).innerHTML || (document.getElementById('body') || {}).value || '';
      var coverImg = document.querySelector('#cover-box img');
      var cat = document.querySelector('select[name=category_id]');
      var catTxt = cat && cat.value !== '0' && cat.selectedIndex > -1 ? cat.options[cat.selectedIndex].text : '';
      var esc = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
      var doc = '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
        '<link rel="stylesheet" href="' + assetUrl + 'css/site.css"><link rel="stylesheet" href="' + assetUrl + 'css/extras.css">' +
        '<style>body{background:var(--bg,#f5f8f6);padding:14px}.article{max-width:760px;margin:auto}</style></head><body class="site"><article class="article">' +
        '<header class="article-head">' + (catTxt ? '<span class="cat-tag">' + esc(catTxt) + '</span>' : '') +
        '<h1>' + (esc(title.value) || 'عنوان الخبر') + '</h1>' + (nf.summary.value ? '<p class="lead">' + esc(nf.summary.value) + '</p>' : '') + '</header>' +
        (coverImg ? '<figure class="article-cover"><img src="' + coverImg.src + '" alt=""></figure>' : '') +
        '<div class="article-body">' + bodyHtml + '</div></article></body></html>';
      frame.srcdoc = doc;
    };
    tools.querySelector('[data-ed-preview]').addEventListener('click', function () {
      var on = !document.body.classList.contains('live-prev');
      document.body.classList.toggle('live-prev', on);
      if (on && !pane) {
        pane = document.createElement('aside'); pane.className = 'live-pane';
        pane.innerHTML = '<div class="lp-head"><strong>المعاينة الحية</strong><span>تتحدّث أثناء الكتابة</span><button type="button" class="btn btn-ghost" data-phone aria-pressed="false">عرض الجوال</button></div><iframe sandbox="" title="معاينة الخبر"></iframe>';
        nf.appendChild(pane); frame = pane.querySelector('iframe');
        ['input', 'change'].forEach(function (ev) { nf.addEventListener(ev, function () { if (document.body.classList.contains('live-prev')) { clearTimeout(timer); timer = setTimeout(render, 450); } }); });
      }
      if (on) render();
    });
  })();

  /* ---------- التعديل السريع في جدول الأخبار ---------- */
  (function () {
    var m = $('#quick-modal'); if (!m) return;
    var f = m.querySelector('form');
    var close = function () { m.hidden = true; document.body.classList.remove('pal-open'); };
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-quick]');
      if (b) {
        var d = JSON.parse(b.getAttribute('data-quick'));
        f.id.value = d.id; f.title.value = d.title; f.category_id.value = d.cat || 0; f.slug.value = d.slug || '';
        if (f.is_featured) f.is_featured.checked = !!d.feat; if (f.is_breaking) f.is_breaking.checked = !!d.brk;
        m.hidden = false; document.body.classList.add('pal-open'); f.title.focus(); return;
      }
      if (e.target.closest('[data-quick-close]') || e.target === m) close();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !m.hidden) close(); });
  })();

  /* ---------- لوحة الأوامر Ctrl+K ---------- */
  (function () {
    var items = [];
    $$('.side-link, .side-sublink').forEach(function (a) {
      var t = (a.textContent || '').replace(/\d+\s*$/, '').trim(); if (t && a.href) items.push({ t: t, u: a.href, k: 'انتقال' });
    });
    var extra = (window.__palette || []).concat(window.__tabs || []);
    extra.forEach(function (x) { items.push(x); });
    var found = [], timer = null, box = null, inp = null, list = null, sel = 0, shown = [];
    var norm = function (s) { return (s || '').toLowerCase().replace(/[\u064B-\u065F]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي'); };
    function draw() {
      var q = norm(inp.value.trim());
      shown = items.filter(function (i) { return !q || norm(i.t).indexOf(q) > -1; }).slice(0, 12);
      var qq = inp.value.trim();
      shown = shown.concat(found);
      if (qq.length > 1) shown.push({ t: 'ابحث في الأخبار عن «' + qq + '»', u: (window.__newsUrl || '') + '?q=' + encodeURIComponent(qq), k: 'بحث' });
      sel = Math.min(sel, Math.max(0, shown.length - 1));
      list.innerHTML = '';
      shown.forEach(function (i, n) {
        var a = document.createElement('a'); a.href = i.u; a.className = 'pal-i' + (n === sel ? ' is-on' : '');
        var s = document.createElement('span'); s.textContent = i.t; var k = document.createElement('small'); k.textContent = i.k || '';
        a.appendChild(s); a.appendChild(k); list.appendChild(a);
      });
      if (!shown.length) list.innerHTML = '<div class="pal-empty">لا نتائج</div>';
    }
    function open() {
      if (!box) {
        box = document.createElement('div'); box.className = 'pal'; box.hidden = true;
        box.innerHTML = '<div class="pal-card" role="dialog" aria-modal="true" aria-label="لوحة الأوامر"><input type="text" class="pal-in" placeholder="اكتب للانتقال أو البحث... (Esc للإغلاق)" aria-label="بحث سريع"><div class="pal-list"></div></div>';
        document.body.appendChild(box); inp = box.querySelector('input'); list = box.querySelector('.pal-list');
        inp.addEventListener('input', function () {
          sel = 0; found = []; draw(); clearTimeout(timer);
          var q = inp.value.trim(); if (q.length < 2) return;
          timer = setTimeout(function () {
            fetch(window.__searchApi + '?q=' + encodeURIComponent(q)).then(function (r) { return r.json(); }).then(function (d) {
              if (inp.value.trim() !== q) return;
              found = (d.items || []).map(function (x) { return { t: x.title, u: x.url, k: 'خبر منشور' }; }); draw();
            }).catch(function () {});
          }, 350);
        });
        box.addEventListener('click', function (e) { if (e.target === box) hide(); });
        inp.addEventListener('keydown', function (e) {
          if (e.key === 'ArrowDown') { e.preventDefault(); sel = (sel + 1) % Math.max(1, shown.length); draw(); }
          else if (e.key === 'ArrowUp') { e.preventDefault(); sel = (sel - 1 + shown.length) % Math.max(1, shown.length); draw(); }
          else if (e.key === 'Enter' && shown[sel]) { e.preventDefault(); location.href = shown[sel].u; }
        });
      }
      box.hidden = false; document.body.classList.add('pal-open'); inp.value = ''; found = []; sel = 0; draw(); inp.focus();
    }
    function hide() { box.hidden = true; document.body.classList.remove('pal-open'); }
    document.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && (e.key === 'k' || e.key === 'K' || e.key === 'ل')) { e.preventDefault(); box && !box.hidden ? hide() : open(); }
      else if (e.key === 'Escape' && box && !box.hidden) hide();
    });
    var btn = $('[data-palette-open]'); if (btn) btn.addEventListener('click', open);
  })();
})();
