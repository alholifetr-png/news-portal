/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : custom/plugins/ai-copilot/assets/copilot.js
 *  Description : واجهة المساعد الذكي
 *  Version     : 2.0.8 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
(function () {
  'use strict';

  var cfg = window.__aiCopilot || null;
  if (!cfg || !cfg.endpoint) return;

  function csrfToken() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return (m && m.content) || cfg.csrf || '';
  }

  function postFormData(fd) {
    return fetch(cfg.endpoint, {
      method: 'POST',
      body: fd,
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    }).then(function (r) {
      return r.text().then(function (txt) {
        var j = null;
        try { j = JSON.parse(txt); } catch (e) {}
        if (!j || typeof j !== 'object') {
          var snippet = (txt || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140);
          throw new Error('استجابة غير صالحة (HTTP ' + r.status + ')' + (snippet ? ': ' + snippet : ''));
        }
        if (!r.ok || !j.ok) {
          throw new Error(j.error || ('فشل الطلب (HTTP ' + r.status + ')'));
        }
        return j;
      });
    });
  }

  function postOp(op, data) {
    var fd = new FormData();
    fd.append('_csrf', csrfToken());
    fd.append('aic_ajax', '1');
    fd.append('op', op);
    Object.keys(data || {}).forEach(function (k) {
      if (data[k] !== undefined && data[k] !== null) fd.append(k, String(data[k]));
    });
    return postFormData(fd);
  }

  /* ---------- معاينة الصور المحددة (حتى 3 صور) ---------- */
  function renderVisPreview(inputEl, previewEl) {
    if (!inputEl || !previewEl) return;
    previewEl.innerHTML = '';
    var files = Array.prototype.slice.call(inputEl.files || []);
    if (files.length > 3) {
      alert('الحد الأقصى 3 صور؛ سيتم اعتماد أول 3 صور فقط.');
      files = files.slice(0, 3);
    }
    files.forEach(function (f, i) {
      var wrap = document.createElement('div');
      wrap.className = 'aic-vis-thumb';
      var img = document.createElement('img');
      img.alt = '';
      var url = URL.createObjectURL(f);
      img.onload = function () { URL.revokeObjectURL(url); };
      img.src = url;
      var tag = document.createElement('span');
      tag.textContent = i === 0 ? 'غلاف' : 'صورة ' + (i + 1);
      wrap.appendChild(img);
      wrap.appendChild(tag);
      previewEl.appendChild(wrap);
    });
  }

  /* ---------- صياغة خبر من صور ونقاط (من صفحة المدير الذكي) ---------- */
  var visForm = document.getElementById('aic-page-vision-form');
  var visFiles = document.getElementById('aic-page-vis-files');
  var visPreview = document.getElementById('aic-page-vis-preview');
  var visPoints = document.getElementById('aic-page-vis-points');
  var visOut = document.getElementById('aic-page-vis-out');

  if (visFiles && visPreview) {
    visFiles.addEventListener('change', function () {
      renderVisPreview(visFiles, visPreview);
    });
  }
  if (visForm && visFiles && visPoints && visOut) {
    visForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var files = Array.prototype.slice.call(visFiles.files || [], 0, 3);
      if (!files.length) {
        alert('أرفق صورة واحدة على الأقل.');
        return;
      }
      var btn = visForm.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      visOut.hidden = false;
      visOut.textContent = 'جاري رفع الصور وتحليلها بصرياً وصياغة الخبر…';

      var fd = new FormData();
      fd.append('_csrf', csrfToken());
      fd.append('aic_ajax', '1');
      fd.append('op', 'compose_from_media');
      fd.append('save_draft', '1');
      fd.append('points', visPoints.value);
      files.forEach(function (f) { fd.append('images[]', f); });

      postFormData(fd).then(function (res) {
        visOut.innerHTML = '';
        var p = document.createElement('p');
        p.textContent = res.message || 'تم إنشاء المسودة بنجاح.';
        var b = document.createElement('strong');
        b.style.display = 'block';
        b.style.margin = '6px 0';
        b.textContent = res.title || '';
        visOut.appendChild(p);
        visOut.appendChild(b);
        if (res.link) {
          var a = document.createElement('a');
          a.className = 'btn btn-primary btn-sm';
          a.href = res.link;
          a.textContent = 'فتح المسودة في محرر الخبر';
          visOut.appendChild(a);
        }
        visForm.reset();
        if (visPreview) visPreview.innerHTML = '';
      }).catch(function (err) {
        visOut.textContent = err.message;
      }).finally(function () {
        if (btn) btn.disabled = false;
      });
    });
  }

  /* ---------- الدرج العائم ---------- */
  var fab = document.getElementById('aic-fab');
  var drawer = document.getElementById('aic-drawer');
  var closeBtn = document.getElementById('aic-drawer-close');

  function toggleDrawer(show) {
    if (!drawer) return;
    drawer.hidden = show === undefined ? !drawer.hidden : !show;
    if (!drawer.hidden) {
      var inp = drawer.querySelector('input');
      if (inp) inp.focus();
    }
  }
  if (fab && drawer) fab.addEventListener('click', function () { toggleDrawer(); });
  if (closeBtn) closeBtn.addEventListener('click', function () { toggleDrawer(false); });
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-aic-open-drawer]')) toggleDrawer(true);
  });

  /* ---------- المحادثة وعرض بطاقات الإجراءات ---------- */
  function appendMsg(box, role, text, actions, usedTools) {
    var div = document.createElement('div');
    div.className = 'aic-msg ' + (role === 'user' ? 'is-user' : (role === 'err' ? 'is-err' : 'is-bot'));

    var p = document.createElement('p');
    p.textContent = text;
    div.appendChild(p);

    if (Array.isArray(usedTools) && usedTools.length) {
      var sm = document.createElement('small');
      sm.className = 'aic-tools-used';
      sm.textContent = 'البيانات المستخدمة: ' + usedTools.join('، ');
      div.appendChild(sm);
    }

    (Array.isArray(actions) ? actions : []).forEach(function (act) {
      if (!act || !act.type) return;
      var card = document.createElement('div');
      card.className = 'aic-action-card';

      var head = document.createElement('div');
      head.className = 'aic-action-head';

      var badge = document.createElement('strong');
      badge.textContent = 'إجراء مقترح للتأكيد:';

      var runBtn = document.createElement('button');
      runBtn.type = 'button';
      runBtn.className = 'btn btn-primary btn-sm';
      runBtn.textContent = act.label || 'تأكيد التنفيذ';

      runBtn.onclick = function () {
        runBtn.disabled = true;
        runBtn.textContent = 'جاري التنفيذ…';
        postOp('execute_action', {
          action_type: act.type,
          params: JSON.stringify(act.params || {})
        }).then(function (r) {
          card.innerHTML = '';
          var ok = document.createElement('span');
          ok.textContent = r.message || 'تم التنفيذ بنجاح.';
          card.appendChild(ok);
          if (r.link) {
            var a = document.createElement('a');
            a.className = 'btn btn-soft btn-sm';
            a.href = r.link;
            a.textContent = r.link_label || 'عرض';
            card.appendChild(a);
          }
        }).catch(function (err) {
          runBtn.disabled = false;
          runBtn.textContent = act.label || 'إعادة المحاولة';
          badge.textContent = err.message;
        });
      };

      head.appendChild(badge);
      head.appendChild(runBtn);
      card.appendChild(head);

      if (act.summary) {
        var sum = document.createElement('div');
        sum.className = 'aic-action-summary';
        sum.textContent = act.summary;
        card.appendChild(sum);
      }

      div.appendChild(card);
    });

    box.appendChild(div);
    box.scrollTop = box.scrollHeight;
  }

  function sendChat(chatWrap, text) {
    var box = chatWrap.querySelector('[data-aic-messages]');
    var input = chatWrap.querySelector('input');
    var btn = chatWrap.querySelector('button[type="submit"]');
    if (!text || !box) return;

    appendMsg(box, 'user', text);
    if (input) input.value = '';
    if (btn) btn.disabled = true;

    var wait = document.createElement('div');
    wait.className = 'aic-msg is-bot';
    wait.textContent = 'يفحص البيانات ويحضّر الرد…';
    box.appendChild(wait);
    box.scrollTop = box.scrollHeight;

    postOp('chat', { message: text }).then(function (res) {
      wait.remove();
      appendMsg(box, 'bot', res.reply || '—', res.proposed_actions || [], res.used_tools || []);
    }).catch(function (err) {
      wait.remove();
      appendMsg(box, 'err', err.message);
    }).finally(function () {
      if (btn) btn.disabled = false;
    });
  }

  document.querySelectorAll('[data-aic-chat]').forEach(function (chatWrap) {
    var form = chatWrap.querySelector('[data-aic-chat-form]');
    if (!form) return;
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var inp = form.querySelector('input');
      if (inp && inp.value.trim()) sendChat(chatWrap, inp.value.trim());
    });
  });

  document.querySelectorAll('[data-aic-prompt]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var chatWrap = document.querySelector('.aic-page [data-aic-chat]');
      if (chatWrap) sendChat(chatWrap, btn.getAttribute('data-aic-prompt'));
    });
  });

  document.addEventListener('click', function (e) {
    var rst = e.target.closest('[data-aic-reset-chat]');
    if (!rst) return;
    postOp('chat_reset', {}).then(function () {
      document.querySelectorAll('[data-aic-messages]').forEach(function (box) {
        box.innerHTML = '';
        appendMsg(box, 'bot', 'بدأت محادثة جديدة. كيف أساعدك؟');
      });
    });
  });

  /* ---------- التقارير التنفيذية ---------- */
  var dashBriefBtn = document.getElementById('aic-dash-brief');
  var dashBriefOut = document.getElementById('aic-dash-brief-out');
  if (dashBriefBtn && dashBriefOut) {
    dashBriefBtn.addEventListener('click', function () {
      dashBriefBtn.disabled = true;
      dashBriefOut.hidden = false;
      dashBriefOut.textContent = 'جاري تحليل أداء الموقع والأمان…';
      postOp('daily_report', {}).then(function (res) {
        dashBriefOut.innerHTML = '';
        var h = document.createElement('h4');
        h.textContent = res.title || 'التقرير التنفيذي';
        var p = document.createElement('p');
        p.style.whiteSpace = 'pre-line';
        p.textContent = res.body || '';
        dashBriefOut.appendChild(h);
        dashBriefOut.appendChild(p);
      }).catch(function (err) {
        dashBriefOut.textContent = err.message;
      }).finally(function () {
        dashBriefBtn.disabled = false;
      });
    });
  }

  var genRepBtn = document.getElementById('aic-gen-report');
  var repList = document.getElementById('aic-reports-list');
  if (genRepBtn && repList) {
    genRepBtn.addEventListener('click', function () {
      genRepBtn.disabled = true;
      postOp('daily_report', {}).then(function (res) {
        var det = document.createElement('details');
        det.className = 'aic-rep-item';
        det.open = true;
        var sum = document.createElement('summary');
        var b = document.createElement('b');
        b.textContent = res.title || 'تقرير تنفيذي';
        var sm = document.createElement('small');
        sm.textContent = 'الآن';
        sum.appendChild(b);
        sum.appendChild(sm);
        var body = document.createElement('div');
        body.className = 'aic-rep-body';
        body.style.whiteSpace = 'pre-line';
        body.textContent = res.body || '';
        det.appendChild(sum);
        det.appendChild(body);
        var emp = repList.querySelector('.muted-center');
        if (emp) emp.remove();
        repList.prepend(det);
      }).catch(function (err) {
        alert(err.message);
      }).finally(function () {
        genRepBtn.disabled = false;
      });
    });
  }

  /* ---------- التذكيرات والمهام ---------- */
  var remForm = document.getElementById('aic-rem-form');
  var tasksUl = document.getElementById('aic-tasks');
  if (remForm && tasksUl) {
    remForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(remForm);
      var titleVal = String(fd.get('title') || '');
      var noteVal = String(fd.get('note') || '');
      postOp('reminder_add', {
        title: titleVal,
        remind_at: fd.get('remind_at'),
        repeat_mode: fd.get('repeat_mode') || 'none',
        role_target: fd.get('role_target') || '',
        note: noteVal
      }).then(function (res) {
        var emp = tasksUl.querySelector('[data-empty]');
        if (emp) emp.remove();

        var li = document.createElement('li');
        li.setAttribute('data-task-id', res.id);

        var tBtn = document.createElement('button');
        tBtn.type = 'button';
        tBtn.className = 'ib';
        tBtn.setAttribute('data-task-toggle', '');
        tBtn.title = 'تبديل الإنجاز';
        tBtn.textContent = '✓';

        var txt = document.createElement('div');
        txt.className = 'aic-task-txt';
        var b = document.createElement('b');
        b.textContent = titleVal;
        var sm = document.createElement('small');
        sm.textContent = (res.remind_at || '') + (noteVal ? ' — ' + noteVal : '');
        txt.appendChild(b);
        txt.appendChild(sm);

        var dBtn = document.createElement('button');
        dBtn.type = 'button';
        dBtn.className = 'ib danger';
        dBtn.setAttribute('data-task-del', '');
        dBtn.title = 'حذف';
        dBtn.textContent = '✕';

        li.appendChild(tBtn);
        li.appendChild(txt);
        li.appendChild(dBtn);
        tasksUl.prepend(li);

        remForm.querySelector('[name="title"]').value = '';
        remForm.querySelector('[name="note"]').value = '';
      }).catch(function (err) {
        alert(err.message);
      });
    });

    tasksUl.addEventListener('click', function (e) {
      var li = e.target.closest('li[data-task-id]');
      if (!li) return;
      var id = li.getAttribute('data-task-id');
      if (e.target.closest('[data-task-toggle]')) {
        postOp('reminder_toggle', { id: id }).then(function (res) {
          li.classList.toggle('is-done', !!res.is_done);
        });
      } else if (e.target.closest('[data-task-del]')) {
        postOp('reminder_delete', { id: id }).then(function () {
          li.remove();
        });
      }
    });
  }
})();