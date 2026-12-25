/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/ai.js
 *  Description : أزرار التلخيص والترجمة بالذكاء الاصطناعي (القارئ والمحرر)
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
/* التلخيص والترجمة بالذكاء الاصطناعي — القارئ (#ai-tools) والمحرر (#ai-editor) */
(function () {
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  function call(endpoint, data) {
    var fd = new FormData();
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'استجابة غير متوقعة من السيرفر.' }; }); })
      .catch(function () { return { ok: false, error: 'تعذّر الاتصال بالسيرفر.' }; });
  }
  function busy(btn, on) {
    if (!btn) return;
    btn.disabled = on;
    btn.classList.toggle('is-busy', on);
    if (on) { btn.dataset.l = btn.querySelector('span').textContent; btn.querySelector('span').textContent = 'جارٍ المعالجة…'; }
    else if (btn.dataset.l) { btn.querySelector('span').textContent = btn.dataset.l; }
  }
  function paragraphs(box, text) {
    box.innerHTML = '';
    text.split(/\n\s*\n|\n(?=•)/).forEach(function (p) {
      p = p.trim(); if (!p) return;
      var el = document.createElement('p'); el.textContent = p; box.appendChild(el);
    });
  }

  /* ---------- القارئ ---------- */
  var root = document.getElementById('ai-tools');
  if (root) {
    var out = root.querySelector('.ai-out'), head = root.querySelector('.ai-head strong'), body = root.querySelector('.ai-body'),
        note = root.querySelector('.ai-note'), sel = root.querySelector('select[name="lang"]');
    function show(title, dir) { out.hidden = false; out.dir = dir || 'rtl'; head.textContent = title; out.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
    root.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ai]'); if (!b) return;
      var act = b.getAttribute('data-ai');
      if (act === 'close') { out.hidden = true; return; }
      var data = { mode: 'reader', action: act, id: root.dataset.id };
      if (act === 'translate') data.lang = sel.value;
      busy(b, true); note.textContent = '';
      call(root.dataset.endpoint, data).then(function (r) {
        busy(b, false);
        if (!r.ok) { show('تعذّر التنفيذ', 'rtl'); body.innerHTML = ''; var p = document.createElement('p'); p.className = 'ai-err'; p.textContent = r.error || 'حدث خطأ.'; body.appendChild(p); return; }
        if (act === 'summary') {
          show('ملخص الخبر بالذكاء الاصطناعي', 'rtl'); paragraphs(body, r.text);
          note.textContent = 'ملخص مُولَّد آليًا وقد لا يغني عن قراءة الخبر كاملًا.';
        } else {
          var opt = sel.options[sel.selectedIndex], rtl = opt.getAttribute('data-dir') === 'rtl';
          show('ترجمة الخبر — ' + opt.textContent, rtl ? 'rtl' : 'ltr');
          var lines = r.text.split('\n'); var t = lines.shift().trim(); paragraphs(body, lines.join('\n'));
          var h = document.createElement('h4'); h.textContent = t; body.insertBefore(h, body.firstChild);
          note.textContent = 'ترجمة آلية قد تحتوي على أخطاء' + (r.truncated ? ' — تُرجمت بداية الخبر فقط لطوله.' : '.');
        }
      });
    });
  }

  /* ---------- المحرر ---------- */
  var ed = document.getElementById('ai-editor');
  if (ed) {
    var title = document.getElementById('title'), sum = document.getElementById('summary'), bodyEl = document.getElementById('body'),
        res = ed.querySelector('.ai-result'), ta = ed.querySelector('textarea'), lang = ed.querySelector('select');
    function html() { var a = document.querySelector('#news-form .ed-area'); return a ? a.innerHTML : bodyEl.value; }
    ed.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ai]'); if (!b) return;
      var act = b.getAttribute('data-ai');
      if (act === 'copy') { ta.select(); try { document.execCommand('copy'); b.querySelector('span').textContent = 'تم النسخ ✓'; } catch (x) {} return; }
      var data = { mode: 'editor', action: act, title: title.value, text: html() };
      if (act === 'translate') data.lang = lang.value;
      busy(b, true);
      call(ed.dataset.endpoint, data).then(function (r) {
        busy(b, false);
        if (!r.ok) { alert(r.error || 'حدث خطأ.'); return; }
        if (act === 'summary') {
          if (sum.value.trim() && !confirm('سيُستبدل الملخص الحالي بالملخص المُولَّد. متابعة؟')) return;
          sum.value = r.text.replace(/^[•\-\*]\s*/gm, '').replace(/\n+/g, ' ').trim().slice(0, 600);
          sum.dispatchEvent(new Event('input', { bubbles: true }));
          sum.focus();
        } else {
          res.hidden = false; ta.value = r.text; ta.dir = lang.options[lang.selectedIndex].getAttribute('data-dir') || 'ltr';
        }
      });
    });
  }
})();
