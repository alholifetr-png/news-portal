/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/site.js
 *  Description : سكربت الموقع العام
 *  Version     : 2.8.0 (Hooks API 1)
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

  /* Toast أنيق */
  window.nrToast = function (msg, ms) {
    ms = ms || 2200;
    var wrap = document.querySelector('.nr-toast-wrap');
    if (!wrap) {
      wrap = document.createElement('div');
      wrap.className = 'nr-toast-wrap';
      document.body.appendChild(wrap);
    }
    var t = document.createElement('div');
    t.className = 'nr-toast';
    t.setAttribute('role', 'status');
    t.textContent = msg;
    wrap.appendChild(t);
    requestAnimationFrame(function () { t.classList.add('is-show'); });
    setTimeout(function () {
      t.classList.remove('is-show');
      setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, 300);
    }, ms);
  };

  /* حفظ سريع على البطاقات + أزرار data-save */
  (function () {
    var K = 'newsroom_saved';
    function loadIds() {
      try { return JSON.parse(localStorage.getItem(K) || '[]').filter(function (x) { return +x > 0; }); }
      catch (e) { return []; }
    }
    function saveIds(ids) {
      try { localStorage.setItem(K, JSON.stringify(ids.slice(0, 50))); } catch (e) {}
    }
    function syncButtons() {
      var ids = loadIds();
      document.querySelectorAll('[data-save]').forEach(function (b) {
        var id = +b.getAttribute('data-save');
        var on = ids.indexOf(id) >= 0;
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        b.classList.toggle('is-on', on);
        var sp = b.querySelector('span');
        if (sp && !b.classList.contains('card-save-btn')) sp.textContent = on ? 'محفوظ' : 'حفظ';
      });
    }
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-save]');
      if (!b) return;
      e.preventDefault();
      e.stopPropagation();
      var id = +b.getAttribute('data-save');
      if (!id) return;
      var ids = loadIds();
      var i = ids.indexOf(id);
      if (i >= 0) {
        ids.splice(i, 1);
        if (window.nrToast) nrToast('أُزيل من المحفوظات');
      } else {
        ids.unshift(id);
        if (window.nrToast) nrToast('حُفظ للقراءة لاحقاً');
      }
      saveIds(ids);
      syncButtons();
    });
    syncButtons();
  })();


  /* تمرير لا نهائي لقوائم الأخبار */
  var feed = document.querySelector('[data-infinite]');
  if (feed) {
    var page = parseInt(feed.getAttribute('data-page') || '1', 10);
    var total = parseInt(feed.getAttribute('data-total') || '0', 10);
    var per = parseInt(feed.getAttribute('data-per') || '12', 10);
    var loading = false;
    var done = page * per >= total;
    var status = document.querySelector('[data-infinite-status]');
    var fallback = document.querySelector('[data-infinite-fallback]');
    if (fallback && total > per) {
      /* نخفي الباجينيشن التقليدي عند دعم التمرير */
      fallback.hidden = true;
    }
    function loadMore() {
      if (loading || done) return;
      loading = true;
      if (status) { status.hidden = false; status.querySelector('.infinite-loading').hidden = false; status.querySelector('.infinite-end').hidden = true; }
      var next = page + 1;
      var url = feed.getAttribute('data-feed-url') + '?page=' + next + '&order=' + encodeURIComponent(feed.getAttribute('data-order') || 'latest');
      var cat = feed.getAttribute('data-cat');
      var tag = feed.getAttribute('data-tag');
      var excl = feed.getAttribute('data-exclude');
      var perAttr = feed.getAttribute('data-per');
      if (cat) url += '&cat=' + encodeURIComponent(cat);
      if (tag) url += '&tag=' + encodeURIComponent(tag);
      if (excl) url += '&exclude=' + encodeURIComponent(excl);
      if (perAttr) url += '&per=' + encodeURIComponent(perAttr);
      fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (!data || !data.ok) throw new Error('bad');
          if (data.html) {
            var tmp = document.createElement('div');
            tmp.innerHTML = data.html;
            while (tmp.firstChild) feed.appendChild(tmp.firstChild);
          }
          page = data.page || next;
          done = !data.has_more;
          if (done && status) {
            status.querySelector('.infinite-loading').hidden = true;
            status.querySelector('.infinite-end').hidden = false;
          }
        })
        .catch(function () {
          if (fallback) fallback.hidden = false;
          done = true;
        })
        .finally(function () {
          loading = false;
          if (done && status && status.querySelector('.infinite-end').hidden) status.hidden = true;
        });
    }
    if ('IntersectionObserver' in window) {
      var sentinel = document.createElement('div');
      sentinel.setAttribute('data-infinite-sentinel', '');
      sentinel.style.height = '1px';
      feed.parentNode.appendChild(sentinel);
      var io = new IntersectionObserver(function (entries) {
        if (entries[0].isIntersecting) loadMore();
      }, { rootMargin: '400px 0px' });
      io.observe(sentinel);
    } else if (fallback) {
      fallback.hidden = false;
    }
  }

})();

/* مكتبة الصوتيات: قائمة التشغيل، إيقاف المشغّلات الأخرى، والمشغّل العائم */
(function () {
  document.addEventListener('play', function (e) {
    if (e.target.tagName !== 'AUDIO') return;
    document.querySelectorAll('audio,video').forEach(function (m) { if (m !== e.target) m.pause(); });
  }, true);

  document.querySelectorAll('[data-playlist]').forEach(function (box) {
    var audio = box.querySelector('[data-pl-audio]');
    if (!audio) return;
    var title = box.querySelector('[data-pl-title]');
    var art = box.querySelector('[data-pl-art]');
    var buttons = Array.prototype.slice.call(box.querySelectorAll('button[data-src]'));
    function load(btn) {
      audio.src = btn.getAttribute('data-src');
      title.textContent = btn.getAttribute('data-title');
      var cover = btn.getAttribute('data-cover');
      var row = btn.closest('li').querySelector('.audio-track-art');
      art.innerHTML = '';
      if (cover) { var img = document.createElement('img'); img.src = cover; img.alt = ''; art.appendChild(img); }
      else if (row) art.appendChild(row.firstElementChild.cloneNode(true));
      box.querySelectorAll('.audio-track').forEach(function (li) { li.classList.toggle('is-on', li === btn.closest('li')); });
      var p = audio.play();
      if (p && p.catch) p.catch(function () {});
    }
    buttons.forEach(function (b) { b.addEventListener('click', function () { load(b); }); });
    audio.addEventListener('ended', function () {
      var current = box.querySelector('.audio-track.is-on button[data-src]');
      var next = buttons[buttons.indexOf(current) + 1];
      if (next) load(next);
    });
  });

  var sticky = document.querySelector('[data-audio-sticky]');
  var player = sticky && sticky.querySelector('audio');
  if (player) {
    window.addEventListener('scroll', function () {
      var stuck = sticky.classList.contains('is-stuck');
      var out = sticky.getBoundingClientRect().bottom < 60;
      if (out && !stuck && !player.paused) {
        sticky.style.minHeight = sticky.offsetHeight + 'px';
        sticky.classList.add('is-stuck');
      } else if (!out && stuck) {
        sticky.classList.remove('is-stuck');
        sticky.style.minHeight = '';
      }
    }, { passive: true });
  }
})();
