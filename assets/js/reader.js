/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/reader.js
 *  Description : القارئ الصوتي للأخبار (Web Speech API)
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
/* القارئ الصوتي للأخبار — Web Speech API (يعمل في المتصفح بدون سيرفر) */
(function () {
  'use strict';
  var root = document.getElementById('tts');
  var body = document.getElementById('article-body');
  if (!root || !body) return;
  var synth = window.speechSynthesis;
  if (!synth || typeof SpeechSynthesisUtterance === 'undefined') { root.remove(); return; }

  var $ = function (s) { return root.querySelector(s); };
  var btnPlay = $('[data-tts="play"]'), btnStop = $('[data-tts="stop"]'), btnPrev = $('[data-tts="prev"]'), btnNext = $('[data-tts="next"]');
  var selRate = $('[data-tts="rate"]'), selVoice = $('[data-tts="voice"]'), bar = $('[data-tts="bar"]'), note = $('[data-tts="note"]'), label = $('[data-tts="label"]');
  var title = root.getAttribute('data-title') || '', summary = root.getAttribute('data-summary') || '';

  /* تقسيم النص إلى مقاطع قصيرة (بعض المتصفحات توقف المقاطع الطويلة) */
  function build() {
    var items = [];
    function add(text, el) {
      text = (text || '').replace(/\s+/g, ' ').trim();
      if (!text) return;
      var parts = text.match(/[^.!؟?؛;\n]+[.!؟?؛;]?/g) || [text], cur = '';
      parts.forEach(function (p) {
        if ((cur + p).length > 170 && cur) { items.push({ t: cur.trim(), el: el }); cur = ''; }
        cur += p + ' ';
        while (cur.length > 220) { var cut = cur.lastIndexOf(' ', 200); if (cut < 60) cut = 200; items.push({ t: cur.slice(0, cut).trim(), el: el }); cur = cur.slice(cut); }
      });
      if (cur.trim()) items.push({ t: cur.trim(), el: el });
    }
    add(title, null);
    add(summary, null);
    var blocks = body.querySelectorAll('p,h2,h3,h4,li,blockquote');
    for (var i = 0; i < blocks.length; i++) {
      var b = blocks[i];
      if (b.closest('figure,figcaption,script,style,iframe,.ad') || (b.tagName !== 'BLOCKQUOTE' && b.querySelector('p,li,blockquote'))) continue;
      add(b.textContent, b);
    }
    return items;
  }

  var chunks = [], idx = 0, state = 'idle', voices = [], runId = 0, lastEl = null;

  function loadVoices() {
    var all = synth.getVoices() || [];
    voices = all.filter(function (v) { return /^ar/i.test(v.lang); });
    var keep = selVoice.value;
    selVoice.innerHTML = '';
    voices.forEach(function (v, i) {
      var o = document.createElement('option'); o.value = String(i); o.textContent = v.name.replace(/^(Microsoft|Google)\s*/i, '') + ' — ' + v.lang; selVoice.appendChild(o);
    });
    if (keep && selVoice.querySelector('[value="' + keep + '"]')) selVoice.value = keep;
    selVoice.hidden = voices.length < 2;
    note.hidden = voices.length > 0 || all.length === 0;
    note.textContent = voices.length ? '' : 'لم نجد صوتاً عربياً في متصفحك/جهازك؛ سيُستخدم الصوت الافتراضي وقد تكون القراءة غير واضحة.';
  }
  loadVoices();
  if (synth.addEventListener) synth.addEventListener('voiceschanged', loadVoices);
  try { var sv = localStorage.getItem('tts_rate'); if (sv) selRate.value = sv; } catch (e) {}

  function setUi() {
    root.setAttribute('data-state', state);
    btnPlay.setAttribute('aria-label', state === 'playing' ? 'إيقاف مؤقت' : 'استماع');
    label.textContent = state === 'playing' ? 'إيقاف مؤقت' : (state === 'paused' ? 'متابعة' : 'استمع للخبر');
    btnStop.hidden = btnPrev.hidden = btnNext.hidden = state === 'idle';
    bar.style.width = chunks.length ? Math.round((idx / chunks.length) * 100) + '%' : '0%';
  }
  function mark(el) {
    if (lastEl && lastEl !== el) lastEl.classList.remove('tts-now');
    if (el) { el.classList.add('tts-now'); var r = el.getBoundingClientRect(); if (r.top < 80 || r.bottom > innerHeight - 80) el.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
    lastEl = el;
  }
  function clearMark() { if (lastEl) lastEl.classList.remove('tts-now'); lastEl = null; }

  function speak() {
    var my = ++runId;
    synth.cancel();
    if (idx >= chunks.length) { stop(); return; }
    var c = chunks[idx], u = new SpeechSynthesisUtterance(c.t);
    var v = voices[parseInt(selVoice.value || '0', 10)] || voices[0];
    u.lang = v ? v.lang : 'ar-SA';
    if (v) { try { u.voice = v; } catch (e) {} }
    u.rate = parseFloat(selRate.value) || 1;
    u.onend = function () { if (my !== runId || state !== 'playing') return; idx++; speak(); };
    u.onerror = function (e) { if (my !== runId) return; if (e && (e.error === 'canceled' || e.error === 'interrupted')) return; stop(); };
    mark(c.el); setUi();
    setTimeout(function () { if (my === runId) synth.speak(u); }, 30);
  }
  function play() { if (!chunks.length) chunks = build(); if (!chunks.length) return; state = 'playing'; speak(); }
  function pause() { state = 'paused'; runId++; synth.cancel(); setUi(); } /* نعيد القراءة من بداية المقطع عند المتابعة — أكثر ثباتاً بين المتصفحات */
  function stop() { state = 'idle'; runId++; synth.cancel(); idx = 0; clearMark(); setUi(); }
  function jump(d) { idx = Math.max(0, Math.min(chunks.length - 1, idx + d)); if (state === 'playing') speak(); else { setUi(); } }

  btnPlay.addEventListener('click', function () { if (state === 'playing') pause(); else play(); });
  btnStop.addEventListener('click', stop);
  btnPrev.addEventListener('click', function () { jump(-1); });
  btnNext.addEventListener('click', function () { jump(1); });
  selRate.addEventListener('change', function () { try { localStorage.setItem('tts_rate', selRate.value); } catch (e) {} if (state === 'playing') speak(); });
  selVoice.addEventListener('change', function () { if (state === 'playing') speak(); });
  window.addEventListener('pagehide', function () { synth.cancel(); });
  setUi();
})();
