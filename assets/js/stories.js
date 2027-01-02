/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/stories.js
 *  Description : قصص الأخبار وزر العودة للأعلى
 *  Version     : 2.8.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
/* قصص الأخبار وزر العودة للأعلى */
(function () {
  'use strict';
  var calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; }
  function btn(cls, text, label, fn) { var b = el('button', cls, text); b.type = 'button'; if (label) b.setAttribute('aria-label', label); b.onclick = fn; return b; }

  // زر العودة للأعلى مع حلقة تقدّم التمرير
  var top = btn('np-top', '↑', 'العودة إلى الأعلى', function () { scrollTo({ top: 0, behavior: calm ? 'auto' : 'smooth' }); });
  document.body.appendChild(top);
  function onScroll() {
    var max = document.documentElement.scrollHeight - innerHeight;
    top.style.setProperty('--p', max > 0 ? Math.min(100, scrollY / max * 100) : 0);
    top.classList.toggle('is-on', scrollY > 500);
  }
  addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  // القصص: في الصفحة الرئيسية فقط
  var brand = document.querySelector('.header .brand'), main = document.getElementById('main');
  var norm = function (p) { return p.replace(/index\.php$/, ''); };
  if (!brand || !main || norm(location.pathname) !== norm(brand.pathname) || location.search) return;

  var items = [], used = {};
  main.querySelectorAll('.card-overlay, .card-news').forEach(function (c) {
    var a = c.querySelector('.card-overlay-link, h3 a'), img = c.querySelector('img'), h = c.querySelector('h2, h3');
    if (items.length >= 10 || !a || !img || !h || used[a.href]) return;
    used[a.href] = 1;
    var set = (img.getAttribute('srcset') || '').split(',').pop().trim().split(/\s+/)[0];
    var tag = c.querySelector('.cat-tag, [class*="tag"]');
    items.push({ url: a.href, title: h.textContent.trim(), thumb: img.getAttribute('src'), full: set || img.getAttribute('src'), tag: tag ? tag.textContent.trim() : '' });
  });
  if (items.length < 3) return;

  var seen = [];
  try { seen = JSON.parse(localStorage.getItem('np_seen_stories') || '[]'); } catch (e) {}
  if (!Array.isArray(seen)) seen = [];

  var strip = el('nav', 'np-stories container'); strip.setAttribute('aria-label', 'قصص الأخبار');
  var bubbles = items.map(function (it, i) {
    var b = btn('np-bubble' + (seen.indexOf(it.url) > -1 ? ' is-seen' : ''), '', it.title, function () { open(i); });
    var ring = el('span', 'np-ring'), im = el('img'); im.src = it.thumb; im.alt = '';
    ring.appendChild(im); b.appendChild(ring); b.appendChild(el('span', 'np-bubble-t', it.title)); strip.appendChild(b);
    return b;
  });
  main.insertBefore(strip, main.firstChild);

  var dlg = el('dialog', 'np-story'); dlg.setAttribute('aria-label', 'عارض القصص');
  var bars = el('div', 'np-bars'), pic = el('img', 'np-pic'), info = el('div', 'np-info'),
    tag = el('span', 'np-tag'), title = el('h2'), link = el('a', 'np-read', 'اقرأ الخبر');
  items.forEach(function () { bars.appendChild(el('i')).appendChild(el('b')); });
  info.append(tag, title, link);
  var pause = btn('np-pause', 'إيقاف مؤقت', '', function () { setPaused(!paused); });
  dlg.append(bars, pic,
    btn('np-nav np-prev', '', 'القصة السابقة', function () { show(cur - 1); }),
    btn('np-nav np-next', '', 'القصة التالية', function () { show(cur + 1); }),
    info, pause, btn('np-x', '✕', 'إغلاق', function () { dlg.close(); }));
  document.body.appendChild(dlg);

  var cur = 0, paused = false;
  function setPaused(v) { paused = v; dlg.classList.toggle('is-paused', v); pause.textContent = v ? 'متابعة' : 'إيقاف مؤقت'; }
  function show(i) {
    if (i >= items.length) return dlg.close();
    cur = Math.max(0, i);
    var it = items[cur];
    pic.src = it.full; pic.alt = it.title; title.textContent = it.title; tag.textContent = it.tag; tag.hidden = !it.tag; link.href = it.url;
    [].forEach.call(bars.children, function (bar, k) {
      bar.className = k < cur ? 'done' : '';
      if (k === cur) { void bar.offsetWidth; bar.className = 'live'; }
    });
    bubbles[cur].classList.add('is-seen');
    if (seen.indexOf(it.url) < 0) { seen = seen.concat(it.url).slice(-60); try { localStorage.setItem('np_seen_stories', JSON.stringify(seen)); } catch (e) {} }
  }
  function open(i) { setPaused(calm); dlg.classList.toggle('is-calm', calm); dlg.showModal(); document.body.style.overflow = 'hidden'; show(i); }
  dlg.addEventListener('close', function () { document.body.style.overflow = ''; });
  bars.addEventListener('animationend', function () { show(cur + 1); });
  dlg.addEventListener('keydown', function (e) {
    e.stopPropagation(); // منع تعارض اختصارات القارئ
    if (e.key === 'ArrowLeft') show(cur + 1);
    if (e.key === 'ArrowRight') show(cur - 1);
  });
})();
