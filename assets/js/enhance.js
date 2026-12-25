/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/enhance.js
 *  Description : تحسينات القارئ: متابعة القراءة، مشاركة الاقتباس، السجل، اختصارات لوحة المفاتيح
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
/* تحسينات القارئ — كل البيانات محلية في متصفح الزائر */
(function () {
  'use strict';
  var d = document;
  function load(k, def) { try { var v = JSON.parse(localStorage.getItem(k)); return v && typeof v === 'object' ? v : def; } catch (e) { return def; } }
  function store(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
  function toast(m) { if (window.nrToast) window.nrToast(m); }
  function el(tag, cls, text) { var n = d.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; }
  function btn(text, fn, cls) { var b = el('button', cls, text); b.type = 'button'; b.addEventListener('click', fn); return b; }
  var smooth = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';

  var HK = 'nr_history', history_ = load(HK, []);
  if (!Array.isArray(history_)) history_ = [];
  var body = d.getElementById('article-body');
  var id = body ? +body.getAttribute('data-article-id') : 0;

  function newsId(href) { var m = /(?:article\.php\?id=|\/news\/)(\d+)/.exec(href || ''); return m ? +m[1] : 0; }

  /* تمييز العناوين المقروءة */
  var read = {};
  history_.forEach(function (h) { read[h.id] = true; });
  Array.prototype.forEach.call(d.querySelectorAll('h2 a, h3 a'), function (a) {
    if (read[newsId(a.getAttribute('href'))]) a.classList.add('nr-read');
  });

  if (id) {
    /* سجل القراءة */
    var h1 = d.querySelector('.article-head h1');
    history_ = history_.filter(function (h) { return h.id !== id; });
    history_.unshift({ id: id, t: h1 ? h1.textContent.trim() : d.title, u: location.pathname + location.search, at: Date.now() });
    store(HK, history_.slice(0, 20));

    /* متابعة القراءة */
    var PK = 'nr_positions', pos = load(PK, {}), timer = null;
    var ratio = function () { var r = body.getBoundingClientRect(); return body.offsetHeight ? Math.min(1, Math.max(0, -r.top / body.offsetHeight)) : 0; };
    var was = +pos[id] || 0;
    if (was > 0.15 && was < 0.85 && !location.hash && window.pageYOffset < 200) {
      var bar = el('div', 'nr-resume');
      bar.setAttribute('role', 'status');
      bar.appendChild(el('span', '', 'توقفت عند ' + Math.round(was * 100) + '٪ من هذا الخبر'));
      bar.appendChild(btn('متابعة القراءة', function () {
        window.scrollTo({ top: body.getBoundingClientRect().top + window.pageYOffset + was * body.offsetHeight, behavior: smooth });
        bar.remove();
      }, 'nr-go'));
      var x = btn('×', function () { bar.remove(); });
      x.setAttribute('aria-label', 'إغلاق');
      bar.appendChild(x);
      d.body.appendChild(bar);
      setTimeout(function () { bar.remove(); }, 12000);
    }
    var savePos = function () {
      var p = ratio();
      if (p < 0.05) return; /* لا نمسح الموضع القديم بمجرد فتح الصفحة */
      if (p >= 0.85) delete pos[id]; else pos[id] = Math.round(p * 1000) / 1000;
      var keys = Object.keys(pos);
      if (keys.length > 30) delete pos[keys[0]];
      store(PK, pos);
    };
    window.addEventListener('scroll', function () { clearTimeout(timer); timer = setTimeout(savePos, 300); }, { passive: true });
  }

  /* مشاركة الاقتباس */
  if (body) {
    var pop = el('div', 'nr-quote'), quote = '';
    pop.hidden = true;
    var link = function () { var c = d.querySelector('link[rel="canonical"]'); return c ? c.href : location.href.split('#')[0]; };
    var full = function () { return '«' + quote + '»\n' + link(); };
    var hide = function () { pop.hidden = true; };
    pop.appendChild(btn('نسخ', function () {
      if (navigator.clipboard) navigator.clipboard.writeText(full()).then(function () { toast('نُسخ الاقتباس'); }, function () { toast('تعذّر النسخ'); });
      else toast('تعذّر النسخ');
      hide();
    }));
    pop.appendChild(btn('واتساب', function () { window.open('https://wa.me/?text=' + encodeURIComponent(full()), '_blank', 'noopener'); hide(); }));
    pop.appendChild(btn('X', function () {
      var q = quote.length > 220 ? quote.slice(0, 217) + '…' : quote;
      window.open('https://twitter.com/intent/tweet?text=' + encodeURIComponent('«' + q + '»') + '&url=' + encodeURIComponent(link()), '_blank', 'noopener');
      hide();
    }));
    pop.addEventListener('mousedown', function (e) { e.preventDefault(); });
    d.body.appendChild(pop);
    var wait = null;
    d.addEventListener('selectionchange', function () {
      clearTimeout(wait);
      wait = setTimeout(function () {
        var s = window.getSelection();
        var text = s && !s.isCollapsed ? s.toString().replace(/\s+/g, ' ').trim() : '';
        if (text.length < 15 || !body.contains(s.anchorNode) || !body.contains(s.focusNode)) { hide(); return; }
        quote = text.slice(0, 600);
        var r = s.getRangeAt(0).getBoundingClientRect();
        pop.hidden = false;
        var w = pop.offsetWidth;
        pop.style.left = Math.max(8, Math.min(window.innerWidth - w - 8, r.left + r.width / 2 - w / 2)) + 'px';
        /* أسفل التحديد كي لا يتعارض مع قائمة الجوال */
        pop.style.top = Math.min(window.innerHeight - pop.offsetHeight - 8, r.bottom + 12) + 'px';
      }, 250);
    });
    window.addEventListener('scroll', hide, { passive: true });
  }

  /* قائمة «قرأتها مؤخراً» في صفحة المحفوظات */
  var box = d.getElementById('nr-history');
  if (box && history_.length) {
    var list = d.getElementById('nr-history-list');
    history_.forEach(function (h) {
      if (typeof h.u !== 'string' || h.u.charAt(0) !== '/' || h.u.charAt(1) === '/') return;
      var li = el('li'), a = el('a', '', String(h.t || ''));
      a.href = h.u;
      li.appendChild(a);
      list.appendChild(li);
    });
    box.hidden = false;
    d.getElementById('nr-history-clear').addEventListener('click', function () {
      try { localStorage.removeItem(HK); localStorage.removeItem('nr_positions'); } catch (e) {}
      box.hidden = true;
      toast('مُسح سجل القراءة');
    });
  }

  /* اختصارات لوحة المفاتيح */
  var help = null;
  function toggleHelp(force) {
    if (!help) {
      help = el('div', 'nr-help');
      help.setAttribute('role', 'dialog');
      help.setAttribute('aria-label', 'اختصارات لوحة المفاتيح');
      help.hidden = true;
      help.appendChild(el('strong', '', 'اختصارات لوحة المفاتيح'));
      [['/', 'البحث'], ['t', 'الوضع الليلي / النهاري'], ['s', 'حفظ الخبر'], ['?', 'هذه المساعدة'], ['Esc', 'إغلاق']].forEach(function (k) {
        var p = el('p'); p.appendChild(el('kbd', '', k[0])); p.appendChild(el('span', '', k[1])); help.appendChild(p);
      });
      help.appendChild(btn('إغلاق', function () { help.hidden = true; }));
      d.body.appendChild(help);
    }
    help.hidden = force === false ? true : !help.hidden;
  }
  d.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { if (help) toggleHelp(false); return; }
    if (e.ctrlKey || e.metaKey || e.altKey || e.repeat) return;
    if (e.target.closest && e.target.closest('input,textarea,select,[contenteditable]')) return;
    /* e.code يجعل الاختصار يعمل ولوحة المفاتيح عربية */
    var target = null;
    if (e.key === '?' || e.key === '؟') { e.preventDefault(); toggleHelp(); return; }
    if (e.code === 'Slash' && !e.shiftKey) target = d.querySelector('.search input[type="search"]');
    if (target) { e.preventDefault(); target.focus(); return; }
    if (e.code === 'KeyT') target = d.querySelector('[data-theme-toggle]');
    else if (e.code === 'KeyS') target = d.querySelector('.article-tools [data-save]');
    if (target) { e.preventDefault(); target.click(); }
  });

  /* حالة الاتصال */
  window.addEventListener('offline', function () { toast('انقطع الاتصال بالإنترنت'); });
  window.addEventListener('online', function () { toast('عاد الاتصال'); });
})();

/* ============================================================
   حركات الظهور التدرجية عند التمرير — custom/assets/custom.js
   ============================================================ */
(function () {
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduce || !('IntersectionObserver' in window)) return;

  document.addEventListener('DOMContentLoaded', function () {
    var targets = document.querySelectorAll('.card-news, .cat-block, .widget, .card-video, .album, .band-photos .photo');
    if (!targets.length) return;

    document.documentElement.classList.add('np-rev-ready');
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-in');
          io.unobserve(entry.target);
        }
      });
    }, { rootMargin: '0px 0px -30px 0px', threshold: 0.05 });

    targets.forEach(function (el, idx) {
      el.classList.add('np-reveal');
      el.style.transitionDelay = ((idx % 4) * 55) + 'ms';
      var r = el.getBoundingClientRect();
      if (r.top < window.innerHeight) {
        el.classList.add('is-in');
      } else {
        io.observe(el);
      }
    });

    // ضمان عدم بقاء أي عنصر مخفياً لأي سبب
    setTimeout(function () {
      document.querySelectorAll('.np-reveal:not(.is-in)').forEach(function (el) {
        var r = el.getBoundingClientRect();
        if (r.top < window.innerHeight + 120) el.classList.add('is-in');
      });
    }, 1200);
  });
})();
