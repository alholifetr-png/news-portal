/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/comments.js
 *  Description : محرر ردود الأعضاء + الرد المتداخل
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
(function () {
  'use strict';
  var MAX = 3000, MIN = 2;
  var EMOJIS = ['😀', '😂', '😍', '👍', '👏', '🙏', '❤️', '🔥', '😢', '😡', '🤔', '😮', '🎉', '💯', '🌹', '✅'];

  function esc(s) { return s.replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

  /* تأكيد الحذف */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-confirm]');
    if (b && !window.confirm(b.getAttribute('data-confirm'))) e.preventDefault();
  });

  /* ---------- المحرر ---------- */
  function initEditor(ta) {
    var form = ta.form;
    var wrap = document.createElement('div'); wrap.className = 'ced';
    var bar = document.createElement('div'); bar.className = 'ced-bar';
    var area = document.createElement('div'); area.className = 'ced-area'; area.contentEditable = 'true';
    area.setAttribute('dir', 'rtl'); area.setAttribute('role', 'textbox'); area.setAttribute('aria-multiline', 'true');
    area.setAttribute('aria-label', 'نص التعليق'); area.setAttribute('data-ph', ta.getAttribute('placeholder') || '');
    var foot = document.createElement('div'); foot.className = 'ced-foot';
    var hint = document.createElement('span'); hint.textContent = 'Ctrl + Enter للإرسال';
    var counter = document.createElement('span');
    foot.appendChild(hint); foot.appendChild(counter);
    try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) {}

    var saved = null;
    function saveSel() { var s = window.getSelection(); if (s.rangeCount && area.contains(s.anchorNode)) saved = s.getRangeAt(0).cloneRange(); }
    function restoreSel() { area.focus(); if (saved) { var s = window.getSelection(); s.removeAllRanges(); s.addRange(saved); } }
    ['keyup', 'mouseup', 'blur'].forEach(function (ev) { area.addEventListener(ev, saveSel); });

    function textLen() { return (area.innerText || '').replace(/\s+/g, ' ').trim().length; }
    function sync() {
      var n = textLen();
      ta.value = n ? area.innerHTML : '';
      counter.textContent = n + ' / ' + MAX;
      counter.className = n > MAX ? 'is-over' : '';
    }
    function cmd(c, v) { restoreSel(); document.execCommand(c, false, v || null); saveSel(); sync(); refresh(); }
    function insertText(t) { restoreSel(); document.execCommand('insertText', false, t); saveSel(); sync(); }

    var emojiBox = document.createElement('div'); emojiBox.className = 'ced-emoji';
    EMOJIS.forEach(function (em) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = em; b.setAttribute('aria-label', em);
      b.addEventListener('mousedown', function (e) { e.preventDefault(); });
      b.addEventListener('click', function () { insertText(em); emojiBox.classList.remove('is-open'); });
      emojiBox.appendChild(b);
    });

    var states = {};
    var tools = [
      ['B', 'غامق (Ctrl+B)', function () { cmd('bold'); }, 'bold'],
      ['I', 'مائل (Ctrl+I)', function () { cmd('italic'); }, 'italic'],
      ['U', 'تسطير (Ctrl+U)', function () { cmd('underline'); }, 'underline'],
      ['S', 'يتوسطه خط', function () { cmd('strikeThrough'); }, 'strikeThrough'],
      '|',
      ['•', 'قائمة نقطية', function () { cmd('insertUnorderedList'); }, 'insertUnorderedList'],
      ['1.', 'قائمة رقمية', function () { cmd('insertOrderedList'); }, 'insertOrderedList'],
      ['❝', 'اقتباس', function () { restoreSel(); var inBq = false, n = window.getSelection().anchorNode; while (n && n !== area) { if (n.nodeName === 'BLOCKQUOTE') { inBq = true; break; } n = n.parentNode; } document.execCommand('formatBlock', false, inBq ? 'p' : 'blockquote'); saveSel(); sync(); }],
      '|',
      ['رابط', 'إدراج رابط', function () {
        saveSel();
        var u = window.prompt('أدخل الرابط (https://...)', 'https://');
        if (!u) return;
        u = u.trim();
        if (!/^https?:\/\/[^\s]+$/i.test(u)) { window.alert('الرابط يجب أن يبدأ بـ http:// أو https://'); return; }
        restoreSel();
        var sel = window.getSelection();
        if (sel.isCollapsed) document.execCommand('insertHTML', false, '<a href="' + esc(u) + '">' + esc(u) + '</a>&nbsp;');
        else document.execCommand('createLink', false, u);
        saveSel(); sync();
      }],
      ['فك', 'إزالة الرابط', function () { cmd('unlink'); }],
      '|',
      ['😊', 'إيموجي', function (e) { emojiBox.classList.toggle('is-open'); }],
      ['✕', 'مسح التنسيق', function () { cmd('removeFormat'); }]
    ];
    tools.forEach(function (t) {
      if (t === '|') { var s = document.createElement('span'); s.className = 'ced-sep'; bar.appendChild(s); return; }
      var b = document.createElement('button'); b.type = 'button'; b.textContent = t[0]; b.title = t[1]; b.setAttribute('aria-label', t[1]);
      b.addEventListener('mousedown', function (e) { e.preventDefault(); });
      b.addEventListener('click', t[2]);
      if (t[3]) states[t[3]] = b;
      bar.appendChild(b);
    });
    bar.appendChild(emojiBox);
    function refresh() {
      Object.keys(states).forEach(function (k) {
        var on = false; try { on = document.queryCommandState(k); } catch (e) {}
        states[k].classList.toggle('is-on', !!on);
      });
    }
    area.addEventListener('keyup', refresh); area.addEventListener('mouseup', refresh);
    document.addEventListener('click', function (e) { if (!wrap.contains(e.target)) emojiBox.classList.remove('is-open'); });

    /* لصق كنص نظيف (يمنع تنسيقات وصور المصدر) */
    area.addEventListener('paste', function (e) {
      var cd = e.clipboardData; if (!cd) return;
      e.preventDefault();
      var txt = (cd.getData('text/plain') || '').replace(/\r/g, '');
      var h = txt.split(/\n{2,}/).map(function (p) { return p.trim() ? '<p>' + esc(p.trim()).replace(/\n/g, '<br>') + '</p>' : ''; }).join('');
      document.execCommand('insertHTML', false, h);
    });
    area.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); if (form.requestSubmit) form.requestSubmit(); else form.submit(); }
    });
    area.addEventListener('input', sync);

    ta.removeAttribute('required');
    ta.style.display = 'none';
    ta.parentNode.insertBefore(wrap, ta);
    wrap.appendChild(bar); wrap.appendChild(area); wrap.appendChild(foot);
    sync();

    form.addEventListener('submit', function (e) {
      var n = textLen();
      if (n < MIN) { e.preventDefault(); window.alert('اكتب تعليقاً أولاً (حرفان على الأقل).'); area.focus(); return; }
      if (n > MAX) { e.preventDefault(); window.alert('التعليق طويل جداً (الحد الأقصى ' + MAX + ' حرف).'); return; }
      ta.value = area.innerHTML;
      var btn = form.querySelector('.cmt-submit');
      if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }
    });
    return { focus: function () { area.focus(); }, area: area };
  }

  var form = document.getElementById('cmt-form');
  if (!form) return;
  var ta = form.querySelector('textarea[data-reply-editor]');
  var ed = ta ? initEditor(ta) : null;

  /* ---------- الرد المتداخل: ننقل النموذج تحت التعليق ---------- */
  var wrapHome = document.getElementById('cmt-form-wrap');
  var replyField = form.querySelector('[data-reply-field]');
  var replyingBox = form.querySelector('[data-replying]');
  var replyingName = form.querySelector('[data-replying-name]');

  function setReply(id, name) {
    replyField.value = id || 0;
    if (id) { replyingName.textContent = name || ''; replyingBox.hidden = false; }
    else { replyingBox.hidden = true; replyingName.textContent = ''; }
  }
  function cancelReply() {
    setReply(0);
    if (wrapHome && form.parentNode !== wrapHome) wrapHome.appendChild(form);
  }

  document.addEventListener('click', function (e) {
    var cancel = e.target.closest('[data-cancel-reply]');
    if (cancel) { e.preventDefault(); cancelReply(); return; }
    var r = e.target.closest('.cmt-reply[data-reply]');
    if (!r) return;
    e.preventDefault();
    var item = r.closest('.cmt');
    var main = item && item.querySelector(':scope > .cmt-main');
    if (!main) return;
    setReply(parseInt(r.getAttribute('data-reply'), 10), r.getAttribute('data-name'));
    var actions = main.querySelector(':scope > .cmt-actions');
    if (actions) actions.insertAdjacentElement('afterend', form); else main.appendChild(form);
    if (ed) ed.focus();
    form.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
})();
