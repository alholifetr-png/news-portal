/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/panel.js
 *  Description : سكربت لوحات التحكم
 *  Version     : 2.8.0 (Hooks API 1)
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
  $$('[data-side-mini]').forEach(function (b) {
    b.addEventListener('click', function () {
      var mini = document.body.classList.toggle('side-mini');
      try { localStorage.setItem('np-side', mini ? 'mini' : 'full'); } catch (e) {}
    });
  });
  // إغلاق قائمة الحساب عند النقر خارجها أو بزر Esc
  document.addEventListener('click', function (e) {
    var um = $('.user-menu[open]');
    if (um && !um.contains(e.target)) um.removeAttribute('open');
  });
  document.addEventListener('keydown', function (e) {
    var um = $('.user-menu[open]');
    if (um && e.key === 'Escape') um.removeAttribute('open');
  });

  /* ---------- البحث في الإعدادات ---------- */
  (function () {
    var q = $('#set-q'), nav = $('#settings-stabs');
    if (!q || !nav) return;
    var norm = function (s) { return s.toLowerCase().replace(/[\u064B-\u0652]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي'); };
    function current() { var a = $('.stab.is-active', nav); return a ? a.getAttribute('data-stab-btn') : 'general'; }
    function apply() {
      var v = norm(q.value.trim()), active = current(), hits = 0;
      $$('.set-main section[data-stab]').forEach(function (s) {
        var show = v ? norm(s.textContent).indexOf(v) !== -1 : s.getAttribute('data-stab') === active;
        s.hidden = !show;
        if (show) hits++;
      });
      $('#set-none').hidden = !v || hits > 0;
    }
    q.addEventListener('input', apply);
    q.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    nav.addEventListener('click', function (e) {
      if (!e.target.closest('[data-stab-btn]') || !q.value) return;
      q.value = ''; $('#set-none').hidden = true;
    });
  })();

  /* ---------- تنبيهات ---------- */
  $$('[data-flash-close]').forEach(function (b) { b.addEventListener('click', function () { b.parentNode.remove(); }); });
  // تأكيدات [data-confirm] تُعالج لاحقاً بنافذة dialog موحّدة (تجنب تعارض confirm المزدوج الذي يمنع الحفظ)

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
  $$('[data-credit-open]').forEach(function (b) {
    b.addEventListener('click', function () { var d = document.getElementById('credit-modal'); if (d && d.showModal) d.showModal(); });
  });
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
      cid.value = 0; box.innerHTML = '<span>اسحب صورة هنا أو اختر</span>'; clr.hidden = true; markDirty();
    });
    ['dragenter', 'dragover'].forEach(function (ev) {
      box.addEventListener(ev, function (e) { e.preventDefault(); e.stopPropagation(); box.classList.add('is-drop'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      box.addEventListener(ev, function (e) { e.preventDefault(); e.stopPropagation(); box.classList.remove('is-drop'); });
    });
    box.addEventListener('drop', function (e) {
      var files = Array.prototype.slice.call((e.dataTransfer && e.dataTransfer.files) || []).filter(function (f) {
        return /^image\//.test(f.type) || /\.(jpe?g|png|gif|webp)$/i.test(f.name);
      });
      if (!files.length) return;
      box.classList.add('is-uploading');
      uploadOne(files[0], 0, {
        progress: function () {},
        done: function (item) {
          cid.value = item.id;
          box.innerHTML = '';
          var im = document.createElement('img'); im.src = item.thumb || item.url; im.alt = '';
          box.appendChild(im);
          clr.hidden = false; box.classList.remove('is-uploading'); markDirty();
        },
        fail: function (msg) {
          box.classList.remove('is-uploading');
          if (window.nrToast) nrToast(msg); else alert(msg);
        }
      }, true);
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
  // مزامنة كل المحررات contentEditable قبل إرسال أي نموذج (capture)
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || !f.querySelector) return;
    f.querySelectorAll('textarea[data-editor]').forEach(function (ta) {
      var area = ta.parentNode && ta.parentNode.querySelector('.ed-area');
      if (area) ta.value = area.innerHTML;
    });
  }, true);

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

    // لصق صور من الحافظة أو نص نظيف
    area.addEventListener('paste', function (e) {
      var cd = e.clipboardData; if (!cd) return;
      var files = [];
      if (cd.items) {
        for (var i = 0; i < cd.items.length; i++) {
          if (cd.items[i].type && cd.items[i].type.indexOf('image/') === 0) {
            var f = cd.items[i].getAsFile(); if (f) files.push(f);
          }
        }
      }
      if (files.length) {
        e.preventDefault();
        saveSel();
        files.forEach(function (file) {
          uploadOne(file, 0, {
            progress: function () {},
            done: function (item) {
              html('<p><img src="' + esc(item.url) + '" alt="' + esc(item.alt || item.title || '') + '"></p>');
            },
            fail: function (msg) { if (window.nrToast) nrToast(msg); else alert(msg); }
          }, false);
        });
        return;
      }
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
        pane.innerHTML = '<div class="lp-head"><strong>المعاينة الحية</strong><span class="lp-modes"><button type="button" class="lp-mode is-on" data-lp-w="desktop" title="سطح المكتب">سطح المكتب</button><button type="button" class="lp-mode" data-lp-w="mobile" title="جوال">جوال</button></span><span>تتحدّث أثناء الكتابة</span></div><iframe sandbox="" title="معاينة الخبر"></iframe>';
        nf.appendChild(pane); frame = pane.querySelector('iframe');
        pane.querySelectorAll('[data-lp-w]').forEach(function (b) {
          b.addEventListener('click', function () {
            pane.querySelectorAll('[data-lp-w]').forEach(function (x) { x.classList.remove('is-on'); });
            b.classList.add('is-on');
            pane.classList.toggle('is-mobile', b.getAttribute('data-lp-w') === 'mobile');
          });
        });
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
    var extra = window.__palette || [];
    extra.forEach(function (x) { items.push(x); });
    var box = null, inp = null, list = null, sel = 0, shown = [];
    var norm = function (s) { return (s || '').toLowerCase().replace(/[\u064B-\u065F]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي'); };
    var liveTimer = null, liveReq = 0;
    function draw(liveExtra) {
      var q = norm(inp.value.trim());
      shown = items.filter(function (i) { return !q || norm(i.t).indexOf(q) > -1; }).slice(0, 10);
      var qq = inp.value.trim();
      if (liveExtra && liveExtra.length) {
        liveExtra.forEach(function (x) { shown.push(x); });
      } else if (qq.length > 1) {
        shown.push({ t: 'ابحث في قائمة الأخبار عن «' + qq + '»', u: (window.__newsUrl || '') + '?q=' + encodeURIComponent(qq), k: 'بحث' });
      }
      sel = Math.min(sel, Math.max(0, shown.length - 1));
      list.innerHTML = '';
      shown.forEach(function (i, n) {
        var a = document.createElement('a'); a.href = i.u; a.className = 'pal-i' + (n === sel ? ' is-on' : '');
        var s = document.createElement('span'); s.textContent = i.t; var k = document.createElement('small'); k.textContent = i.k || '';
        a.appendChild(s); a.appendChild(k); list.appendChild(a);
      });
      if (!shown.length) list.innerHTML = '<div class="pal-empty">لا نتائج</div>';
    }
    function scheduleLive() {
      clearTimeout(liveTimer);
      var qq = inp.value.trim();
      if (qq.length < 2 || !window.__panelSearchUrl) { draw(); return; }
      liveTimer = setTimeout(function () {
        var id = ++liveReq;
        fetch(window.__panelSearchUrl + '?q=' + encodeURIComponent(qq), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            if (id !== liveReq) return;
            draw((data && data.items) || []);
          })
          .catch(function () { if (id === liveReq) draw(); });
      }, 220);
    }
    function open() {
      if (!box) {
        box = document.createElement('div'); box.className = 'pal'; box.hidden = true;
        box.innerHTML = '<div class="pal-card" role="dialog" aria-modal="true" aria-label="لوحة الأوامر"><input type="text" class="pal-in" placeholder="اكتب للانتقال أو البحث... (Esc للإغلاق)" aria-label="بحث سريع"><div class="pal-list"></div></div>';
        document.body.appendChild(box); inp = box.querySelector('input'); list = box.querySelector('.pal-list');
        inp.addEventListener('input', function () { sel = 0; scheduleLive(); });
        box.addEventListener('click', function (e) { if (e.target === box) hide(); });
        inp.addEventListener('keydown', function (e) {
          if (e.key === 'ArrowDown') { e.preventDefault(); sel = (sel + 1) % Math.max(1, shown.length); draw(); }
          else if (e.key === 'ArrowUp') { e.preventDefault(); sel = (sel - 1 + shown.length) % Math.max(1, shown.length); draw(); }
          else if (e.key === 'Enter' && shown[sel]) { e.preventDefault(); location.href = shown[sel].u; }
        });
      }
      box.hidden = false; document.body.classList.add('pal-open'); inp.value = ''; sel = 0; draw(); inp.focus();
    }
    function hide() { box.hidden = true; document.body.classList.remove('pal-open'); }
    document.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && (e.key === 'k' || e.key === 'K' || e.key === 'ل')) { e.preventDefault(); box && !box.hidden ? hide() : open(); }
      else if (e.key === 'Escape' && box && !box.hidden) hide();
    });
    var btn = $('[data-palette-open]'); if (btn) btn.addEventListener('click', open);
  })();

  /* تبديل تبويبات الإعدادات فوراً + شريط حفظ عائم */
  (function () {
    var nav = document.getElementById('settings-stabs');
    var form = document.getElementById('settings-form');
    if (!nav || !form) return;
    var base = nav.getAttribute('data-base') || location.pathname;
    var bar = document.getElementById('settings-save-bar');
    var activeInp = document.getElementById('active-tab');

    function showTab(key) {
      nav.querySelectorAll('[data-stab-btn]').forEach(function (b) {
        b.classList.toggle('is-active', b.getAttribute('data-stab-btn') === key);
      });
      form.querySelectorAll('[data-stab]').forEach(function (sec) {
        if (sec.getAttribute('data-stab') === key) sec.removeAttribute('hidden');
        else sec.setAttribute('hidden', '');
      });
      if (activeInp) activeInp.value = key;
      var url = key === 'general' ? base : (base + (base.indexOf('?') >= 0 ? '&' : '?') + 'tab=' + encodeURIComponent(key));
      try { history.replaceState(null, '', url); } catch (e) {}
    }

    nav.addEventListener('click', function (e) {
      var b = e.target.closest('[data-stab-btn]');
      if (!b) return;
      e.preventDefault();
      showTab(b.getAttribute('data-stab-btn'));
    });

    function markDirty() {
      form.setAttribute('data-dirty', '1');
      document.body.classList.add('settings-dirty');
      if (bar) { bar.hidden = false; requestAnimationFrame(function () { bar.classList.add('is-on'); }); }
    }
    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);
    form.addEventListener('submit', function (ev) {
      if (form.getAttribute('data-saving') === '1') {
        ev.preventDefault();
        return;
      }
      form.setAttribute('data-saving', '1');
      form.setAttribute('data-dirty', '0');
      document.body.classList.remove('settings-dirty');
      // تأكيد أن زر الشريط العائم داخل النموذج يرسل action=save
      if (!form.querySelector('input[name="action"][value="save"]') && !form.querySelector('button[name="action"][value="save"]')) {
        var h = document.createElement('input');
        h.type = 'hidden'; h.name = 'action'; h.value = 'save';
        form.appendChild(h);
      }
      // طبقة «جاري الحفظ» فورية حتى لا تبدو الصفحة معلّقة أثناء انتظار الاستجابة
      if (!document.getElementById('nr-saving-overlay')) {
        var ov = document.createElement('div');
        ov.id = 'nr-saving-overlay';
        ov.setAttribute('role', 'status');
        ov.style.cssText = 'position:fixed;inset:0;z-index:99999;background:rgba(15,23,42,.35);display:flex;align-items:center;justify-content:center;backdrop-filter:blur(2px)';
        ov.innerHTML = '<div style="background:#fff;padding:18px 28px;border-radius:14px;box-shadow:0 10px 40px rgba(0,0,0,.18);font-weight:700;color:#0f172a;font-size:15px">جاري حفظ الإعدادات…</div>';
        document.body.appendChild(ov);
      }
      // عطّل أزرار الحفظ لمنع النقر المزدوج
      form.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = true; });
      if (bar) bar.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
    });
    // إن وُجد شريط الحفظ خارج تدفق النموذج لسبب CSS، اربط الأزرار يدوياً
    if (bar) {
      bar.querySelectorAll('button[type="submit"]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          if (!form.contains(btn)) {
            e.preventDefault();
            if (form.requestSubmit) form.requestSubmit();
            else form.submit();
          }
        });
      });
    }
  })();

  /* نافذة تأكيد مخصصة بدل confirm() */
  (function () {
    var dlg = null, msgEl = null, pending = null;
    function ensure() {
      if (dlg) return;
      dlg = document.createElement('dialog');
      dlg.className = 'modal nr-confirm';
      dlg.innerHTML = '<form method="dialog" class="nr-confirm-card">'
        + '<p class="nr-confirm-msg"></p>'
        + '<div class="nr-confirm-actions">'
        + '<button type="submit" value="cancel" class="btn btn-ghost">إلغاء</button>'
        + '<button type="submit" value="ok" class="btn btn-danger">تأكيد</button>'
        + '</div></form>';
      document.body.appendChild(dlg);
      msgEl = dlg.querySelector('.nr-confirm-msg');
      dlg.addEventListener('close', function () {
        if (pending && dlg.returnValue === 'ok') {
          var fn = pending; pending = null; fn();
        } else { pending = null; }
      });
    }
    document.addEventListener('click', function (e) {
      var el = e.target.closest('[data-confirm]');
      if (!el) return;
      var msg = el.getAttribute('data-confirm');
      if (!msg) return;
      e.preventDefault();
      e.stopImmediatePropagation();
      ensure();
      msgEl.textContent = msg;
      var form = el.closest('form');
      var href = el.getAttribute('href');
      pending = function () {
        if (form && (el.tagName === 'BUTTON' || el.tagName === 'INPUT')) {
          el.removeAttribute('data-confirm');
          if (form.requestSubmit) form.requestSubmit(el);
          else form.submit();
        } else if (href) {
          location.href = href;
        }
      };
      if (typeof dlg.showModal === 'function') dlg.showModal();
      else if (window.confirm(msg)) pending();
    }, true);
  })();

  /* قائمة ⋮ في جداول الأخبار */
  (function () {
    // موضع ثابت حتى لا يقصّ الجدولُ القائمة (overflow)، وتُفتح للأعلى إن ضاق الأسفل
    function place(menu, tog) {
      menu.style.position = 'fixed';
      menu.style.right = menu.style.bottom = 'auto';
      menu.style.left = menu.style.top = '0px';
      menu.style.maxHeight = (window.innerHeight - 16) + 'px';
      menu.style.overflowY = 'auto';
      var o = menu.getBoundingClientRect(), b = tog.getBoundingClientRect();
      var x = Math.max(8, Math.min(b.left, window.innerWidth - o.width - 8));
      var y = b.bottom + 6;
      if (y + o.height > window.innerHeight - 8) y = Math.max(8, b.top - o.height - 6);
      // تعويض إزاحة أي عنصر أب عليه transform
      menu.style.left = (x - o.left) + 'px';
      menu.style.top = (y - o.top) + 'px';
    }
    function closeAll(e) {
      if (e && e.target.closest && e.target.closest('.more-dropdown')) return;
      document.querySelectorAll('.more-dropdown:not([hidden])').forEach(function (d) {
        d.hidden = true;
        var t = d.parentNode.querySelector('.more-toggle');
        if (t) t.setAttribute('aria-expanded', 'false');
      });
    }
    window.addEventListener('scroll', closeAll, true);
    window.addEventListener('resize', function () { closeAll(); });
    document.addEventListener('click', function (e) {
      var tog = e.target.closest('.more-toggle');
      document.querySelectorAll('.more-dropdown:not([hidden])').forEach(function (d) {
        if (!tog || !d.parentNode.contains(tog)) {
          d.hidden = true;
          var t = d.parentNode.querySelector('.more-toggle');
          if (t) t.setAttribute('aria-expanded', 'false');
        }
      });
      if (tog) {
        e.preventDefault();
        var menu = tog.parentNode.querySelector('.more-dropdown');
        if (!menu) return;
        var open = menu.hidden;
        menu.hidden = !open;
        tog.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) place(menu, tog);
      }
    });
  })();


  /* قائمة جاهزية النشر */
  (function () {
    var box = document.getElementById('publish-ready');
    var form = document.getElementById('news-form');
    if (!box || !form) return;
    function check() {
      var miss = [];
      var title = document.getElementById('title');
      var sum = document.getElementById('summary');
      var cat = form.querySelector('select[name="category_id"]');
      var cover = document.getElementById('cover_id');
      var tags = document.getElementById('tags');
      var body = (document.querySelector('.ed-area') || {}).innerHTML || (document.getElementById('body') || {}).value || '';
      var plain = body.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
      if (!title || !title.value.trim()) miss.push('بلا عنوان');
      if (!sum || !sum.value.trim()) miss.push('بلا ملخص');
      if (!cat || cat.value === '0') miss.push('بلا تصنيف');
      if (!cover || !+cover.value) miss.push('بلا صورة غلاف');
      if (!tags || !tags.value.trim()) miss.push('بلا وسوم');
      if (plain.length < 40) miss.push('نص قصير جداً');
      if (!miss.length) { box.hidden = true; box.innerHTML = ''; return; }
      box.hidden = false;
      box.innerHTML = '<span class="pr-label">قبل النشر:</span> ' + miss.map(function (m) { return '<span class="pr-chip">' + m + '</span>'; }).join(' ');
    }
    ['input', 'change'].forEach(function (ev) { form.addEventListener(ev, check); });
    document.addEventListener('np:dirty', check);
    setTimeout(check, 300);
  })();


  /* سحب وإفلات ترتيب أقسام الرئيسية */
  (function () {
    var tbody = document.getElementById('hs-tbody');
    if (!tbody) return;
    var dragRow = null;
    tbody.querySelectorAll('[data-hs-row]').forEach(function (row) {
      row.addEventListener('dragstart', function (e) {
        dragRow = row;
        row.classList.add('is-dragging');
        try { e.dataTransfer.setData('text/plain', 'hs'); e.dataTransfer.effectAllowed = 'move'; } catch (err) {}
      });
      row.addEventListener('dragend', function () {
        row.classList.remove('is-dragging');
        dragRow = null;
        renumber();
        document.body.classList.add('settings-dirty');
        var bar = document.getElementById('settings-save-bar');
        if (bar) { bar.hidden = false; bar.classList.add('is-on'); }
      });
      row.addEventListener('dragover', function (e) {
        e.preventDefault();
        if (!dragRow || dragRow === row) return;
        var rect = row.getBoundingClientRect();
        var before = (e.clientY - rect.top) < rect.height / 2;
        tbody.insertBefore(dragRow, before ? row : row.nextSibling);
      });
    });
    function renumber() {
      tbody.querySelectorAll('[data-hs-order]').forEach(function (inp, i) { inp.value = String(i + 1); });
    }
  })();


  /* تحديد جماعي في مكتبة الصور */
  (function () {
    var bar = document.getElementById('media-bulk-bar');
    var count = document.getElementById('media-bulk-count');
    var all = document.getElementById('media-check-all');
    if (!bar) return;
    function sync() {
      var boxes = document.querySelectorAll('[data-media-check]');
      var n = 0;
      boxes.forEach(function (b) { if (b.checked) n++; });
      bar.hidden = n === 0;
      if (count) count.textContent = n + ' محددة';
      if (all) all.checked = n > 0 && n === boxes.length;
    }
    document.addEventListener('change', function (e) {
      if (e.target.matches('[data-media-check]') || e.target === all) {
        if (e.target === all) {
          document.querySelectorAll('[data-media-check]').forEach(function (b) { b.checked = all.checked; });
        }
        sync();
      }
    });
  })();



  /* إشعارات اللوحة */
  (function () {
    var wrap = document.querySelector('[data-notif-wrap]');
    if (!wrap) return;
    var btn = wrap.querySelector('[data-notif-toggle]');
    var panel = wrap.querySelector('[data-notif-panel]');
    var list = wrap.querySelector('[data-notif-list]');
    var countEl = wrap.querySelector('[data-notif-count]');
    var base = (document.querySelector('meta[name="base-url"]') || {}).content || '';
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var loaded = false;

    function setCount(n) {
      if (!countEl) return;
      n = parseInt(n, 10) || 0;
      countEl.hidden = n <= 0;
      countEl.textContent = n > 99 ? '99+' : String(n);
    }

    function render(items) {
      if (!list) return;
      if (!items || !items.length) {
        list.innerHTML = '<p class="notif-empty">لا إشعارات</p>';
        return;
      }
      list.innerHTML = items.map(function (it) {
        var href = it.link || '#';
        var cls = 'notif-item' + (it.is_read ? '' : ' is-unread');
        var body = it.body ? '<small>' + escapeHtml(it.body) + '</small>' : '';
        var time = it.time ? '<small>' + escapeHtml(it.time) + '</small>' : '';
        return '<a class="' + cls + '" href="' + escapeHtml(href) + '" data-notif-id="' + it.id + '"><b>' + escapeHtml(it.title) + '</b>' + body + time + '</a>';
      }).join('');
    }

    function escapeHtml(s) {
      return String(s || '').replace(/[&<>"']/g, function (c) {
        return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c];
      });
    }

    function load() {
      fetch(base + 'api/panel_notifications.php?action=list', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (!data || !data.ok) return;
          setCount(data.count);
          render(data.items || []);
          loaded = true;
        })
        .catch(function () {});
    }

    function mark(id) {
      var fd = new FormData();
      fd.append('action', 'mark_read');
      fd.append('_csrf', csrf);
      if (id) fd.append('id', String(id));
      fetch(base + 'api/panel_notifications.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (data && data.ok) setCount(data.count);
        })
        .catch(function () {});
    }

    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = panel.hidden;
      panel.hidden = !open;
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open && !loaded) load();
    });
    document.addEventListener('click', function (e) {
      if (!wrap.contains(e.target)) {
        panel.hidden = true;
        btn.setAttribute('aria-expanded', 'false');
      }
    });
    var readAll = wrap.querySelector('[data-notif-read-all]');
    if (readAll) {
      readAll.addEventListener('click', function () {
        mark(null);
        list.querySelectorAll('.is-unread').forEach(function (el) { el.classList.remove('is-unread'); });
        setCount(0);
      });
    }
    list.addEventListener('click', function (e) {
      var a = e.target.closest('[data-notif-id]');
      if (!a) return;
      mark(a.getAttribute('data-notif-id'));
    });
    // تحديث دوري خفيف
    setInterval(function () {
      if (document.hidden) return;
      fetch(base + 'api/panel_notifications.php?action=list', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (data && data.ok) {
            setCount(data.count);
            if (!panel.hidden) render(data.items || []);
          }
        })
        .catch(function () {});
    }, 60000);
  })();


})();

/* مكتبة الصوتيات: رفع متعدد، قراءة المدة، والتحديد الجماعي */
(function () {
  var base = ((document.querySelector('meta[name="base-url"]') || {}).content || '').replace(/\/$/, '');
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  function readDuration(file, cb) {
    var a = new Audio(), url = URL.createObjectURL(file), done = false;
    function finish(v) { if (done) return; done = true; URL.revokeObjectURL(url); cb(v); }
    a.preload = 'metadata';
    a.onloadedmetadata = function () {
      var s = Math.round(a.duration);
      if (!isFinite(s) || s <= 0) return finish('');
      var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), r = ('0' + (s % 60)).slice(-2);
      finish(h ? h + ':' + ('0' + m).slice(-2) + ':' + r : m + ':' + r);
    };
    a.onerror = function () { finish(''); };
    setTimeout(function () { finish(''); }, 4000);
    a.src = url;
  }

  var fileInput = document.querySelector('[data-audio-file]');
  var durInput = document.querySelector('[data-audio-duration]');
  if (fileInput && durInput) {
    fileInput.addEventListener('change', function () {
      if (fileInput.files[0]) readDuration(fileInput.files[0], function (d) { if (d) durInput.value = d; });
    });
  }

  var drop = document.querySelector('[data-audio-drop]');
  if (drop) {
    var input = drop.querySelector('input[type="file"]');
    var list = document.querySelector('[data-audio-list]');
    var busy = false;
    function send(file, duration, li, st, bar, next) {
      var xhr = new XMLHttpRequest(), fd = new FormData();
      var album = document.querySelector('[data-audio-album]');
      var pub = document.querySelector('[data-audio-publish]');
      fd.append('files[]', file);
      fd.append('duration', duration);
      if (album) fd.append('album_id', album.value);
      if (pub && pub.checked) fd.append('publish', '1');
      xhr.open('POST', base + '/api/audio_upload.php');
      xhr.setRequestHeader('X-CSRF-Token', csrf);
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.upload.onprogress = function (e) {
        if (!e.lengthComputable) return;
        var p = Math.round(e.loaded / e.total * 100);
        bar.firstChild.style.width = p + '%'; st.textContent = p + '%';
      };
      function fail(msg) { li.className = 'err'; st.textContent = msg; bar.remove(); next(false); }
      xhr.onload = function () {
        var r = null;
        try { r = JSON.parse(xhr.responseText); } catch (e) {}
        if (r && r.ok) { li.className = 'ok'; st.textContent = 'تم ✓'; bar.remove(); next(true); }
        else fail((r && r.error) || (xhr.status === 413 ? 'الملف أكبر من حد السيرفر.' : 'فشل الرفع (' + xhr.status + ').'));
      };
      xhr.onerror = function () { fail('تعذّر الاتصال بالسيرفر.'); };
      xhr.send(fd);
    }
    function upload(files) {
      if (busy || !files.length) return;
      busy = true;
      var i = 0, ok = 0, failed = 0;
      (function step() {
        if (i >= files.length) {
          busy = false;
          if (ok && !failed) setTimeout(function () { location.reload(); }, 900);
          return;
        }
        var file = files[i++];
        var li = document.createElement('li');
        var name = document.createElement('span'); name.textContent = file.name;
        var bar = document.createElement('span'); bar.className = 'prog'; bar.appendChild(document.createElement('i'));
        var st = document.createElement('span'); st.textContent = '0%';
        li.appendChild(name); li.appendChild(bar); li.appendChild(st);
        list.appendChild(li);
        readDuration(file, function (d) {
          send(file, d, li, st, bar, function (good) { if (good) ok++; else failed++; step(); });
        });
      })();
    }
    drop.addEventListener('click', function (e) { if (e.target !== input) input.click(); });
    input.addEventListener('change', function () { upload(Array.prototype.slice.call(input.files)); input.value = ''; });
    ['dragenter', 'dragover'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
    drop.addEventListener('drop', function (e) { upload(Array.prototype.slice.call(e.dataTransfer.files)); });
  }

  var bar = document.querySelector('[data-audio-bulk]');
  if (bar) {
    var all = bar.querySelector('[data-audio-all]');
    var count = bar.querySelector('[data-audio-count]');
    document.addEventListener('change', function (e) {
      if (e.target !== all && !e.target.matches('[data-audio-check]')) return;
      var boxes = document.querySelectorAll('[data-audio-check]');
      if (e.target === all) boxes.forEach(function (b) { b.checked = all.checked; });
      var n = document.querySelectorAll('[data-audio-check]:checked').length;
      bar.hidden = n === 0;
      count.textContent = n + ' محددة';
      all.checked = n > 0 && n === boxes.length;
    });
  }
})();
