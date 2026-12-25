/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/livesearch.js
 *  Description : البحث الفوري في الهيدر (Live Search) مع التنقل بالأسهم
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
(function () {
  var form = document.querySelector('form.search[data-live]');
  if (!form) return;
  var input = form.querySelector('input[type=search]'), api = form.getAttribute('data-live');
  var box = document.createElement('div'); box.className = 'ls-box'; box.hidden = true; box.setAttribute('role', 'listbox');
  form.appendChild(box); input.setAttribute('autocomplete', 'off'); input.setAttribute('aria-autocomplete', 'list');
  var timer = null, seq = 0, active = -1, cache = {};
  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  function render(items, q) {
    if (!items.length) { box.innerHTML = '<div class="ls-empty">لا نتائج مطابقة لـ «' + esc(q) + '»</div>'; box.hidden = false; active = -1; return; }
    box.innerHTML = items.map(function (it) {
      return '<a role="option" class="ls-item" href="' + esc(it.url) + '">' + (it.img ? '<img src="' + esc(it.img) + '" alt="" loading="lazy">' : '<span class="ls-ph"></span>') +
        '<span><strong>' + esc(it.title) + '</strong><small>' + esc(it.cat) + (it.cat ? ' · ' : '') + esc(it.ago) + '</small></span></a>';
    }).join('') + '<a class="ls-all" href="' + esc(form.action) + '?q=' + encodeURIComponent(q) + '">عرض كل النتائج ←</a>';
    box.hidden = false; active = -1;
  }
  function run() {
    var q = input.value.trim();
    if (q.length < 2) { box.hidden = true; return; }
    if (cache[q]) { render(cache[q], q); return; }
    var my = ++seq;
    fetch(api + '?q=' + encodeURIComponent(q), { credentials: 'omit' }).then(function (r) { return r.json(); }).then(function (j) {
      if (my !== seq) return; cache[q] = j.items || []; render(cache[q], q);
    }).catch(function () {});
  }
  input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 250); });
  input.addEventListener('focus', function () { if (input.value.trim().length >= 2 && box.children.length) box.hidden = false; });
  input.addEventListener('keydown', function (e) {
    var els = box.querySelectorAll('.ls-item,.ls-all');
    if (box.hidden || !els.length) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault(); active = (active + (e.key === 'ArrowDown' ? 1 : -1) + els.length) % els.length;
      Array.prototype.forEach.call(els, function (a, i) { a.classList.toggle('is-active', i === active); });
    } else if (e.key === 'Enter' && active > -1) { e.preventDefault(); location.href = els[active].href; }
    else if (e.key === 'Escape') { box.hidden = true; }
  });
  document.addEventListener('click', function (e) { if (!form.contains(e.target)) box.hidden = true; });
})();
