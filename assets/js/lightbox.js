/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/lightbox.js
 *  Description : عارض صور متن الخبر (Lightbox) مع التنقل والسحب
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
(function () {
  var body = document.getElementById('article-body');
  if (!body) return;
  var imgs = [], idx = 0, box, im, cap, count, lastFocus, x0 = null;
  function collect() {
    imgs = Array.prototype.filter.call(body.querySelectorAll('img'), function (i) {
      return !i.closest('a') && (i.naturalWidth === 0 || i.naturalWidth > 120);
    });
    imgs.forEach(function (i) { i.classList.add('lb-able'); });
  }
  function build() {
    box = document.createElement('div');
    box.className = 'lb'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true'); box.setAttribute('aria-label', 'عرض الصورة');
    box.innerHTML = '<button class="lb-x" type="button" aria-label="إغلاق">&times;</button>' +
      '<button class="lb-n lb-next" type="button" aria-label="التالية">&#8249;</button>' +
      '<button class="lb-n lb-prev" type="button" aria-label="السابقة">&#8250;</button>' +
      '<figure><img alt=""><figcaption></figcaption></figure><span class="lb-c"></span>';
    document.body.appendChild(box);
    im = box.querySelector('img'); cap = box.querySelector('figcaption'); count = box.querySelector('.lb-c');
    box.addEventListener('click', function (e) {
      if (e.target.closest('.lb-x') || e.target === box || e.target.tagName === 'FIGURE') close();
      else if (e.target.closest('.lb-next')) go(1);
      else if (e.target.closest('.lb-prev')) go(-1);
    });
    box.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
    box.addEventListener('touchend', function (e) {
      if (x0 === null) return; var dx = e.changedTouches[0].clientX - x0; x0 = null;
      if (Math.abs(dx) > 50) go(dx < 0 ? 1 : -1);
    });
  }
  function show() {
    var s = imgs[idx]; if (!s) return;
    im.src = s.currentSrc || s.src; im.alt = s.alt || '';
    var f = s.closest('figure'), t = f && f.querySelector('figcaption');
    cap.textContent = (t ? t.textContent : s.alt) || '';
    cap.hidden = !cap.textContent;
    count.textContent = imgs.length > 1 ? (idx + 1) + ' / ' + imgs.length : '';
    box.classList.toggle('lb-single', imgs.length < 2);
  }
  function go(d) { idx = (idx + d + imgs.length) % imgs.length; show(); }
  function open(i) {
    if (!box) build();
    idx = i; lastFocus = document.activeElement; show();
    box.classList.add('is-on'); document.body.classList.add('nav-lock');
    box.querySelector('.lb-x').focus();
  }
  function close() {
    box.classList.remove('is-on'); document.body.classList.remove('nav-lock');
    im.removeAttribute('src');
    if (lastFocus && lastFocus.focus) lastFocus.focus({ preventScroll: true });
  }
  body.addEventListener('click', function (e) {
    var t = e.target; if (t.tagName !== 'IMG') return;
    if (!imgs.length) collect();
    var i = imgs.indexOf(t); if (i < 0) return;
    open(i);
  });
  document.addEventListener('keydown', function (e) {
    if (!box || !box.classList.contains('is-on')) return;
    if (e.key === 'Escape') close();
    else if (e.key === 'ArrowLeft') go(1);
    else if (e.key === 'ArrowRight') go(-1);
  });
  collect();
  window.addEventListener('load', collect);
})();
