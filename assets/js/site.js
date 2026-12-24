/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/site.js
 *  Description : سكربت الموقع العام
 *  Version     : 1.8.5 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
(function () {
  /* درج الجوال + قائمة «المزيد» */
  var navBtn = document.querySelector('[data-nav-toggle]');
  var nav = document.getElementById('site-nav');
  var backdrop = document.querySelector('.drawer-backdrop');
  function setNav(open) {
    if (!nav || !navBtn) return;
    nav.classList.toggle('is-open', open);
    navBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    document.body.classList.toggle('nav-lock', open);
    if (backdrop) {
      if (open) { backdrop.hidden = false; requestAnimationFrame(function () { backdrop.classList.add('is-on'); }); }
      else { backdrop.classList.remove('is-on'); setTimeout(function () { if (!nav.classList.contains('is-open')) backdrop.hidden = true; }, 300); }
    }
    if (open) { var f = nav.querySelector('.drawer-close'); if (f) f.focus(); } else { navBtn.focus({ preventScroll: true }); }
  }
  if (navBtn && nav) {
    navBtn.addEventListener('click', function () { setNav(!nav.classList.contains('is-open')); });
    document.addEventListener('click', function (e) {
      if (e.target.closest('[data-nav-close]') || (nav.classList.contains('is-open') && e.target.closest('#site-nav a'))) setNav(false);
    });
    window.addEventListener('resize', function () { if (window.innerWidth > 760 && nav.classList.contains('is-open')) setNav(false); });
  }
  var more = document.querySelector('.nav-more');
  if (more) {
    var mb = more.querySelector('[data-more-toggle]');
    var setMore = function (o) { more.classList.toggle('is-open', o); mb.setAttribute('aria-expanded', o ? 'true' : 'false'); };
    mb.addEventListener('click', function (e) { e.stopPropagation(); setMore(!more.classList.contains('is-open')); });
    document.addEventListener('click', function (e) { if (!more.contains(e.target)) setMore(false); });
  }
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (nav && nav.classList.contains('is-open')) setNav(false);
    if (more && more.classList.contains('is-open')) { more.classList.remove('is-open'); more.querySelector('[data-more-toggle]').focus(); }
  });

  /* تبويبات الشريط الجانبي */
  Array.prototype.forEach.call(document.querySelectorAll('[data-tabs]'), function (w) {
    var tabs = w.querySelectorAll('.st-tab'), panels = w.querySelectorAll('.st-panel');
    function pick(i, focus) {
      Array.prototype.forEach.call(tabs, function (t, k) {
        var on = k === i; t.classList.toggle('is-active', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); t.tabIndex = on ? 0 : -1;
        panels[k].hidden = !on;
      });
      if (focus) tabs[i].focus();
    }
    Array.prototype.forEach.call(tabs, function (t, i) {
      t.addEventListener('click', function () { pick(i); });
      t.addEventListener('keydown', function (e) {
        var n = tabs.length, k = -1;
        if (e.key === 'ArrowLeft') k = (i + 1) % n; else if (e.key === 'ArrowRight') k = (i - 1 + n) % n;
        if (k > -1) { e.preventDefault(); pick(k, true); }
      });
    });
  });

  /* الشريط العاجل المتبدّل */
  var rot = document.querySelector('[data-rot]');
  if (rot) {
    var items = rot.querySelectorAll('.rot-item'), cur = 0, timer = null;
    var show = function (i) {
      cur = (i + items.length) % items.length;
      Array.prototype.forEach.call(items, function (a, k) { var on = k === cur; a.classList.toggle('is-on', on); a.tabIndex = on ? 0 : -1; a.setAttribute('aria-hidden', on ? 'false' : 'true'); });
    };
    var run = function () { clearInterval(timer); if (items.length > 1) timer = setInterval(function () { show(cur + 1); }, 5000); };
    var tk = rot.closest('.ticker');
    tk.addEventListener('mouseenter', function () { clearInterval(timer); });
    tk.addEventListener('mouseleave', run);
    tk.querySelector('[data-rot-next]').addEventListener('click', function () { show(cur + 1); run(); });
    tk.querySelector('[data-rot-prev]').addEventListener('click', function () { show(cur - 1); run(); });
    run();
  }

  /* نسخ الروابط */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy]');
    if (!btn) return;
    var text = btn.getAttribute('data-copy') || '';
    var done = function () {
      btn.classList.add('is-done');
      setTimeout(function () { btn.classList.remove('is-done'); }, 1800);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(done);
    } else {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); } catch (err) {}
      document.body.removeChild(ta);
      done();
    }
  });

  /* مشاركة عبر تطبيقات الجهاز (Web Share API) */
  if (navigator.share) {
    Array.prototype.forEach.call(document.querySelectorAll('[data-share-url]'), function (b) { b.hidden = false; });
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-share-url]');
      if (!b) return;
      navigator.share({ title: b.getAttribute('data-share-title') || document.title, url: b.getAttribute('data-share-url') }).catch(function () {});
    });
  }

  /* عارض الصور (Lightbox) */
  var tiles = Array.prototype.slice.call(document.querySelectorAll('[data-lightbox]'));
  if (!tiles.length) return;

  var lb, lbImg, lbCap, lbCount, lbPage, idx = 0, touchX = 0;

  function buildLightbox() {
    if (lb) return;
    lb = document.createElement('div');
    lb.className = 'lb';
    lb.setAttribute('role', 'dialog');
    lb.setAttribute('aria-modal', 'true');
    lb.setAttribute('aria-label', 'عارض الصور');
    lb.innerHTML =
      '<span class="lb-count"></span>' +
      '<button type="button" class="lb-close" aria-label="إغلاق">&times;</button>' +
      '<button type="button" class="lb-prev" aria-label="السابق">&#8250;</button>' +
      '<figure><img alt=""><figcaption></figcaption><a class="lb-page" hidden>التعليقات والمشاركة &#8249;</a></figure>' +
      '<button type="button" class="lb-next" aria-label="التالي">&#8249;</button>';
    document.body.appendChild(lb);
    lbImg = lb.querySelector('img');
    lbCap = lb.querySelector('figcaption');
    lbCount = lb.querySelector('.lb-count');
    lbPage = lb.querySelector('.lb-page');

    lb.querySelector('.lb-close').addEventListener('click', closeLb);
    lb.querySelector('.lb-prev').addEventListener('click', function () { showLb(idx - 1); });
    lb.querySelector('.lb-next').addEventListener('click', function () { showLb(idx + 1); });
    lb.addEventListener('click', function (e) { if (e.target === lb) closeLb(); });
    lb.addEventListener('touchstart', function (e) { touchX = e.touches[0].clientX; }, { passive: true });
    lb.addEventListener('touchend', function (e) {
      var dx = e.changedTouches[0].clientX - touchX;
      if (Math.abs(dx) > 45) showLb(dx > 0 ? idx - 1 : idx + 1);
    }, { passive: true });
  }

  function showLb(i) {
    if (!tiles.length) return;
    idx = (i + tiles.length) % tiles.length;
    var el = tiles[idx];
    lbImg.src = el.getAttribute('href') || '';
    lbCap.textContent = el.getAttribute('data-caption') || '';
    lbCount.textContent = (idx + 1) + ' / ' + tiles.length;
    var pg = el.getAttribute('data-page');
    if (pg) { lbPage.href = pg; lbPage.hidden = false; } else { lbPage.hidden = true; }
  }

  function openLb(i) {
    buildLightbox();
    showLb(i);
    lb.classList.add('is-open');
    document.body.style.overflow = 'hidden';
  }

  function closeLb() {
    if (!lb) return;
    lb.classList.remove('is-open');
    document.body.style.overflow = '';
  }

  document.addEventListener('click', function (e) {
    var a = e.target.closest('[data-lightbox]');
    if (!a) return;
    e.preventDefault();
    var i = tiles.indexOf(a);
    openLb(i >= 0 ? i : 0);
  });

  document.addEventListener('keydown', function (e) {
    if (!lb || !lb.classList.contains('is-open')) return;
    if (e.key === 'Escape') closeLb();
    else if (e.key === 'ArrowRight') showLb(idx - 1);
    else if (e.key === 'ArrowLeft') showLb(idx + 1);
  });
})();
/* 1.8.4: محتويات، وضع القراءة، ألوان الأفتار، فيديو عائم */
(function () {
  var all = function (s) { return [].slice.call(document.querySelectorAll(s)); };
  var make = function (tag, cls, text) { var el = document.createElement(tag); el.className = cls; if (text) el.textContent = text; return el; };
  all('.author-av,.cmt-av,.op-av').forEach(function (a) {
    if (a.querySelector('img')) return;
    var key = (a.parentElement.textContent || '').trim().slice(0, 30), h = 0;
    for (var i = 0; i < key.length; i++) h = (h * 31 + key.charCodeAt(i)) % 120;
    a.style.background = 'hsl(' + (110 + h) + ' 45% 32%)'; a.style.color = '#fff';
  });
  var body = document.getElementById('article-body');
  if (body) {
    var hs = body.querySelectorAll('h2,h3');
    if (hs.length >= 3) {
      var toc = make('details', 'toc'); toc.open = true; toc.appendChild(make('summary', '', 'محتويات الخبر'));
      [].forEach.call(hs, function (x, i) { x.id = x.id || 'sec-' + i; var a = make('a', '', x.textContent); a.href = '#' + x.id; toc.appendChild(a); });
      body.parentNode.insertBefore(toc, body);
    }
    var z = make('button', 'zen-btn', 'وضع القراءة'); z.type = 'button';
    z.onclick = function () {
      var on = document.body.classList.toggle('zen'); z.textContent = on ? 'إنهاء وضع القراءة' : 'وضع القراءة';
      body.scrollIntoView();
    };
    document.body.appendChild(z);
  }
  var frame = document.querySelector('.video-frame-lg'), media = frame && frame.querySelector('video,iframe');
  if (media && window.IntersectionObserver) {
    var touched = false;
    media.addEventListener('play', function () { touched = true; });
    addEventListener('blur', function () { if (document.activeElement === media) touched = true; });
    new IntersectionObserver(function (e) {
      var away = !e[0].isIntersecting && e[0].boundingClientRect.top < 0;
      media.classList.toggle('mini', away && touched && !(media.tagName === 'VIDEO' && media.paused));
    }).observe(frame);
  }
})();

/* إشعارات Toast والحفظ السريع */
(function () {
  var K = 'newsroom_saved';
  function read() { try { return JSON.parse(localStorage.getItem(K) || '[]'); } catch (e) { return []; } }
  window.npToast = function (msg) {
    var box = document.getElementById('np-toasts');
    if (!box) { box = document.createElement('div'); box.id = 'np-toasts'; box.setAttribute('role', 'status'); document.body.appendChild(box); }
    var t = document.createElement('div'); t.textContent = msg; box.appendChild(t);
    setTimeout(function () { t.remove(); }, 2800);
  };
  function paint() {
    var ids = read();
    document.querySelectorAll('[data-save]').forEach(function (b) {
      var on = ids.indexOf(+b.getAttribute('data-save')) > -1, s = b.querySelector('span');
      b.setAttribute('aria-pressed', on); b.classList.toggle('is-on', on);
      if (s) s.textContent = on ? 'محفوظ' : 'حفظ';
    });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-save]'); if (!b) return;
    var id = +b.getAttribute('data-save'), ids = read(), i = ids.indexOf(id);
    if (i > -1) ids.splice(i, 1); else ids.unshift(id);
    try { localStorage.setItem(K, JSON.stringify(ids.slice(0, 30))); } catch (err) { npToast('تعذّر الحفظ في هذا المتصفح'); return; }
    paint(); npToast(i > -1 ? 'أُزيل من المحفوظات' : 'حُفظ للقراءة لاحقاً');
  });
  paint();
})();
