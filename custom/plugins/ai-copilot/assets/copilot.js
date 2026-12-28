/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : custom/plugins/ai-copilot/assets/copilot.js
 *  Description : المحرك التفاعلي الشامل للمساعد الذكي، الجلسات، غرفة العمليات، التذكيرات، والرقابة
 *  Version     : 2.2.2
 * ==============================================================
 */
(function () {
  'use strict';

  function boot() {
    var cfg = window.__aiCopilot || null;
    if (!cfg || !cfg.endpoint) return;

    function esc(s) {
      return String(s == null ? '' : s)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    function postForm(op, extra, signal) {
      var fd = new FormData();
      fd.append(cfg.csrfField || '_csrf', cfg.csrf || '');
      fd.append('aic_ajax', '1');
      fd.append('op', op);
      if (extra instanceof FormData) {
        extra.forEach(function (v, k) {
          fd.append(k, v);
        });
      } else if (extra && typeof extra === 'object') {
        Object.keys(extra).forEach(function (k) {
          if (extra[k] !== undefined && extra[k] !== null) {
            fd.append(k, String(extra[k]));
          }
        });
      }
      return fetch(cfg.endpoint, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
        signal: signal
      }).then(function (r) {
        return r.json().catch(function () {
          throw new Error('استجابة غير صالحة من الخادم.');
        }).then(function (j) {
          if (!r.ok || !j.ok) {
            throw new Error(j.error || 'تعذّر تنفيذ الطلب.');
          }
          return j;
        });
      });
    }

    /* ----------------------------------------------------------
     * 1. الزر العائم ودرج المحادثة السريعة
     * ---------------------------------------------------------- */
    var fab = document.getElementById('aic-fab');
    var drawer = document.getElementById('aic-drawer');
    var drawerClose = document.getElementById('aic-drawer-close');

    function setDrawerOpen(open) {
      if (!drawer) return;
      drawer.hidden = !open;
      if (open) {
        var box = drawer.querySelector('[data-aic-messages]');
        if (box) box.scrollTop = box.scrollHeight;
        var inp = drawer.querySelector('[data-aic-chat-form] textarea');
        if (inp && !inp.disabled) setTimeout(function () { inp.focus(); }, 40);
      }
    }

    if (fab && drawer) {
      fab.addEventListener('click', function () {
        setDrawerOpen(drawer.hidden);
      });
    }
    if (drawerClose) {
      drawerClose.addEventListener('click', function () {
        setDrawerOpen(false);
      });
    }
    document.addEventListener('click', function (ev) {
      if (ev.target.closest('[data-aic-open-drawer]')) {
        setDrawerOpen(true);
      }
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && drawer && !drawer.hidden) {
        setDrawerOpen(false);
      }
    });

    /* ----------------------------------------------------------
     * 2. المحادثة الذكية + الخيارات المقترحة + تنفيذ الإجراءات + الجلسات
     * ---------------------------------------------------------- */
    function appendMessage(container, cls, htmlContent) {
      var div = document.createElement('div');
      div.className = 'aic-msg ' + cls;
      div.innerHTML = htmlContent;
      container.appendChild(div);
      container.scrollTop = container.scrollHeight;
      return div;
    }

    /* Markdown مبسط وآمن: يُهرَّب النص أولاً (يطابق aic_md في ui.php) */
    function mdInline(s) {
      return esc(s)
        .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
        .replace(/`([^`]+)`/g, '<code>$1</code>')
        .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer nofollow">$1</a>');
    }

    function md(text) {
      var out = '';
      var list = '';
      String(text || '').split(/\r?\n/).forEach(function (raw) {
        var line = raw.trim();
        var m = line.match(/^[-*•]\s+(.*)$/);
        var tag = m ? 'ul' : '';
        if (!m) {
          m = line.match(/^\d+[.)]\s+(.*)$/);
          tag = m ? 'ol' : '';
        }
        if (list && list !== tag) {
          out += '</' + list + '>';
          list = '';
        }
        if (tag) {
          if (!list) {
            out += '<' + tag + '>';
            list = tag;
          }
          out += '<li>' + mdInline(m[1]) + '</li>';
          return;
        }
        var h = line.match(/^#{1,4}\s+(.*)$/);
        if (h) out += '<h4>' + mdInline(h[1]) + '</h4>';
        else if (line) out += '<p>' + mdInline(line) + '</p>';
      });
      return out + (list ? '</' + list + '>' : '');
    }

    function renderBotResponseHtml(res) {
      var h = '<div class="aic-md">' + md(res.reply) + '</div>';
      if (Array.isArray(res.used_tools) && res.used_tools.length) {
        h += '<span class="aic-tools-used">الأدوات المستخدمة: ' + esc(res.used_tools.join('، ')) + '</span>';
      }
      var actions = Array.isArray(res.proposed_actions) ? res.proposed_actions : [];
      actions.forEach(function (act) {
        if (!act || !act.id) return;
        h += '<div class="aic-action-card">'
          + '<div class="aic-action-head">'
          + '<strong>' + esc(act.label || act.type) + '</strong>'
          + '<button type="button" class="btn btn-gold btn-sm" data-aic-action="' + esc(act.id) + '">تأكيد وتنفيذ</button>'
          + '</div>'
          + (act.summary ? '<div class="aic-action-summary">' + esc(act.summary) + '</div>' : '')
          + (act.details && act.details.length ? '<ul class="aic-action-details">' + act.details.map(function (d) {
            return '<li>' + esc(d) + '</li>';
          }).join('') + '</ul>' : '')
          + '<div class="aic-action-res" hidden></div>'
          + '</div>';
      });
      if (actions.length > 1) {
        h += '<button type="button" class="btn btn-primary btn-sm aic-run-all" data-aic-run-all>تنفيذ كل الإجراءات</button>';
      }
      if (Array.isArray(res.follow_ups) && res.follow_ups.length) {
        h += '<div class="aic-followups">' + res.follow_ups.map(function (fu) {
          return '<button type="button" class="aic-followup-chip" data-aic-pro-followup="' + esc(fu) + '">' + esc(fu) + '</button>';
        }).join('') + '</div>';
      }
      return h;
    }

    function sendChatMessage(chatWrap, text) {
      var msgs = chatWrap.querySelector('[data-aic-messages]');
      var form = chatWrap.querySelector('[data-aic-chat-form]');
      var inp = form ? form.querySelector('textarea') : null;
      var btn = form ? form.querySelector('button[type="submit"]') : null;
      if (!msgs || !text || chatWrap.aicBusy) return;
      chatWrap.aicBusy = true;

      appendMessage(msgs, 'is-user', '<p>' + esc(text) + '</p>');
      var bubble = appendMessage(msgs, 'is-bot', '<p role="status">جاري العمل على طلبك… <span data-aic-sec>0</span> ث</p>'
        + '<button type="button" class="btn btn-ghost btn-sm" data-aic-stop>إيقاف الانتظار</button>');
      var secEl = bubble.querySelector('[data-aic-sec]');
      var started = Date.now();
      var timer = setInterval(function () {
        if (secEl) secEl.textContent = Math.round((Date.now() - started) / 1000);
      }, 1000);
      var abort = window.AbortController ? new AbortController() : null;
      bubble.querySelector('[data-aic-stop]').addEventListener('click', function () {
        if (abort) abort.abort();
      });
      if (btn) btn.disabled = true;

      postForm('chat', { message: text }, abort ? abort.signal : undefined).then(function (res) {
        bubble.innerHTML = renderBotResponseHtml(res);
      }).catch(function (err) {
        bubble.className = 'aic-msg is-err';
        var stopped = err && err.name === 'AbortError';
        bubble.innerHTML = '<p>' + esc(stopped ? 'أوقفت الانتظار. قد يكتمل الرد على الخادم ويظهر بعد تحديث الصفحة.' : err.message) + '</p>'
          + '<button type="button" class="btn btn-soft btn-sm" data-aic-pro-followup="' + esc(text) + '">إعادة المحاولة</button>';
      }).finally(function () {
        clearInterval(timer);
        chatWrap.aicBusy = false;
        if (btn) btn.disabled = false;
        msgs.scrollTop = Math.max(0, bubble.offsetTop - msgs.offsetTop - 10);
        if (inp) inp.focus();
      });
    }

    function runAction(actBtn) {
      var card = actBtn.closest('.aic-action-card');
      var resBox = card ? card.querySelector('.aic-action-res') : null;
      actBtn.disabled = true;
      return postForm('execute_action', { action_id: actBtn.getAttribute('data-aic-action') }).then(function (res) {
        actBtn.textContent = 'تم التنفيذ ✓';
        actBtn.removeAttribute('data-aic-action');
        if (card) card.classList.add('is-done');
        if (resBox) {
          resBox.hidden = false;
          resBox.innerHTML = esc(res.message || 'تم التنفيذ.')
            + (res.link ? ' <a href="' + esc(res.link) + '">' + esc(res.link_label || 'فتح') + '</a>' : '');
        }
        return true;
      }).catch(function (err) {
        actBtn.disabled = false;
        if (resBox) {
          resBox.hidden = false;
          resBox.innerHTML = '<span style="color:var(--red)">' + esc(err.message) + '</span>';
        }
        return false;
      });
    }

    function submitForm(form) {
      var chatWrap = form.closest('[data-aic-chat]');
      var inp = form.querySelector('textarea');
      if (!chatWrap || !inp || chatWrap.aicBusy) return;
      var text = inp.value.trim();
      if (!text) return;
      inp.value = '';
      sendChatMessage(chatWrap, text);
    }

    document.addEventListener('submit', function (ev) {
      var form = ev.target.closest('[data-aic-chat-form]');
      if (!form) return;
      ev.preventDefault();
      submitForm(form);
    });

    document.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Enter' || ev.shiftKey || ev.isComposing || !ev.target.matches('[data-aic-chat-form] textarea')) return;
      ev.preventDefault();
      submitForm(ev.target.closest('form'));
    });

    document.addEventListener('click', function (ev) {
      var fuBtn = ev.target.closest('[data-aic-pro-followup]');
      if (fuBtn) {
        ev.preventDefault();
        var fuWrap = fuBtn.closest('[data-aic-chat]') || document.querySelector('[data-aic-chat]');
        var fuText = (fuBtn.getAttribute('data-aic-pro-followup') || fuBtn.textContent || '').trim();
        if (fuWrap && fuText) {
          sendChatMessage(fuWrap, fuText);
        }
        return;
      }

      var promptBtn = ev.target.closest('[data-aic-prompt]');
      if (promptBtn) {
        var pageChat = document.querySelector('.aic-page [data-aic-chat]') || document.querySelector('[data-aic-chat]');
        if (pageChat) {
          sendChatMessage(pageChat, promptBtn.getAttribute('data-aic-prompt') || '');
        }
        return;
      }

      var resetBtn = ev.target.closest('[data-aic-reset-chat]');
      if (resetBtn) {
        resetBtn.disabled = true;
        postForm('chat_reset', {}).then(function () {
          document.querySelectorAll('[data-aic-messages]').forEach(function (box) {
            box.innerHTML = '<div class="aic-msg is-bot"><p>تم بدء محادثة جديدة. كيف أساعدك الآن؟</p></div>';
          });
        }).catch(function (err) {
          alert(err.message);
        }).finally(function () {
          resetBtn.disabled = false;
        });
        return;
      }

      var runAll = ev.target.closest('[data-aic-run-all]');
      if (runAll) {
        var pending = Array.prototype.slice.call(runAll.closest('.aic-msg').querySelectorAll('[data-aic-action]'));
        if (!pending.length || !window.confirm('سيتم تنفيذ ' + pending.length + ' إجراءات بالترتيب. هل راجعتها؟')) return;
        runAll.disabled = true;
        pending.reduce(function (chain, b) {
          return chain.then(function (ok) { return ok ? runAction(b) : false; });
        }, Promise.resolve(true)).then(function (ok) {
          runAll.textContent = ok ? 'اكتمل التنفيذ ✓' : 'توقف التنفيذ عند أول خطأ';
          runAll.disabled = ok;
        });
        return;
      }

      var actBtn = ev.target.closest('[data-aic-action]');
      if (actBtn) {
        runAction(actBtn);
        return;
      }

      var logBtn = ev.target.closest('[data-aic-log-kind]');
      if (logBtn) {
        var list = document.getElementById('aic-logs-list');
        if (!list) return;
        document.querySelectorAll('[data-aic-log-kind]').forEach(function (b) {
          var active = b === logBtn;
          b.classList.toggle('is-active', active);
          b.classList.toggle('btn-primary', active);
          b.classList.toggle('btn-soft', !active);
        });
        var kind = logBtn.getAttribute('data-aic-log-kind') || 'all';
        list.innerHTML = '<p class="muted-center">جاري تحميل السجلات...</p>';
        postForm('logs_fetch', { kind: kind }).then(function (res) {
          var items = res.items || [];
          if (!items.length) {
            list.innerHTML = '<p class="muted-center">لا توجد سجلات ضمن هذا التصنيف.</p>';
            return;
          }
          list.innerHTML = items.map(function (lg) {
            var sevCls = lg.severity === 'danger' ? 'aic-sev-danger' : (lg.severity === 'warn' ? 'aic-sev-warn' : '');
            return '<div class="aic-log-row ' + sevCls + '">'
              + '<div class="aic-log-head">'
              + '<span class="aic-topic-badge">' + esc(lg.kind) + '</span>'
              + '<b>' + esc(lg.summary) + '</b>'
              + '<small title="' + esc(lg.date_label || '') + '">' + esc(lg.time_ago || '') + '</small>'
              + '</div>'
              + (lg.details ? '<p>' + esc(lg.details.slice(0, 220)) + '</p>' : '')
              + '</div>';
          }).join('');
        }).catch(function (err) {
          list.innerHTML = '<p style="color:var(--red)">' + esc(err.message) + '</p>';
        });
      }
    });

    var sessionSel = document.getElementById('aic-session-select');
    if (sessionSel) {
      sessionSel.addEventListener('change', function () {
        postForm('chat_switch', { sid: sessionSel.value }).then(function () {
          window.location.reload();
        }).catch(function (err) {
          alert(err.message);
        });
      });
    }

    var exportBtn = document.getElementById('aic-chat-export');
    if (exportBtn) {
      exportBtn.addEventListener('click', function () {
        exportBtn.disabled = true;
        postForm('chat_export', {}).then(function (res) {
          var blob = new Blob([res.text || ''], { type: 'text/markdown;charset=utf-8' });
          var url = URL.createObjectURL(blob);
          var a = document.createElement('a');
          a.href = url;
          a.download = res.filename || 'copilot-chat.md';
          document.body.appendChild(a);
          a.click();
          a.remove();
          URL.revokeObjectURL(url);
        }).catch(function (err) {
          alert(err.message);
        }).finally(function () {
          exportBtn.disabled = false;
        });
      });
    }

    /* ----------------------------------------------------------
     * 3. غرفة العمليات السريعة (فجوات المحتوى + حصاد الأسبوع)
     * ---------------------------------------------------------- */
    var gapsBtn = document.getElementById('aic-btn-gaps');
    if (gapsBtn) {
      gapsBtn.addEventListener('click', function () {
        var out = document.getElementById('aic-gaps-out');
        gapsBtn.disabled = true;
        out.hidden = false;
        out.innerHTML = 'جاري تحليل قاعدة البيانات...';
        postForm('content_gaps', {}).then(function (res) {
          var d = res.data || {};
          var h = '<p><strong>ملخص آخر 14 يوماً:</strong> ' + esc(d.published_14d || 0) + ' خبر منشور (بمعدل ' + esc(d.daily_rate || 0) + '/يوم) • مسودات راكدة (+7 أيام): ' + esc(d.stale_drafts_7d || 0) + '</p>';
          if (Array.isArray(d.neglected_categories) && d.neglected_categories.length) {
            h += '<h4>تصنيفات بلا نشر منذ 14 يوماً</h4><ul>' + d.neglected_categories.map(function (c) {
              return '<li>' + esc(c.name) + '</li>';
            }).join('') + '</ul>';
          }
          if (Array.isArray(d.missing_cover_samples) && d.missing_cover_samples.length) {
            h += '<h4>أخبار منشورة بدون صورة غلاف</h4><ul>' + d.missing_cover_samples.map(function (n) {
              return '<li><a href="' + esc((cfg.editBase || '') + n.id) + '">' + esc(n.title) + '</a></li>';
            }).join('') + '</ul>';
          }
          if (Array.isArray(d.missing_summary_samples) && d.missing_summary_samples.length) {
            h += '<h4>أخبار منشورة بدون ملخص (SEO)</h4><ul>' + d.missing_summary_samples.map(function (n) {
              return '<li><a href="' + esc((cfg.editBase || '') + n.id) + '">' + esc(n.title) + '</a></li>';
            }).join('') + '</ul>';
          }
          if (!((d.neglected_categories || []).length || (d.missing_cover_samples || []).length || (d.missing_summary_samples || []).length)) {
            h += '<p>ممتاز! لا توجد فجوات أو نواقص واضحة خلال آخر 14 يوماً.</p>';
          }
          out.innerHTML = h;
        }).catch(function (err) {
          out.innerHTML = '<span style="color:var(--red)">' + esc(err.message) + '</span>';
        }).finally(function () {
          gapsBtn.disabled = false;
        });
      });
    }

    var weeklyBtn = document.getElementById('aic-btn-weekly-digest');
    if (weeklyBtn) {
      weeklyBtn.addEventListener('click', function () {
        var out = document.getElementById('aic-weekly-out');
        weeklyBtn.disabled = true;
        out.hidden = false;
        out.innerHTML = 'جاري تجميع أهم أخبار الأسبوع وصياغة المسودة...';
        postForm('weekly_digest', {}).then(function (res) {
          out.innerHTML = '<p><strong>' + esc(res.message || 'تم التوليد.') + '</strong></p>'
            + (res.link ? '<a class="btn btn-primary btn-sm" href="' + esc(res.link) + '">' + esc(res.link_label || 'فتح في المحرر') + '</a>' : '');
        }).catch(function (err) {
          out.innerHTML = '<span style="color:var(--red)">' + esc(err.message) + '</span>';
        }).finally(function () {
          weeklyBtn.disabled = false;
        });
      });
    }

    /* ----------------------------------------------------------
     * 4. نموذج الرؤية البصرية في صفحة المساعد (صور + نقاط -> مسودة)
     * ---------------------------------------------------------- */
    var visFiles = document.getElementById('aic-page-vis-files');
    var visPreview = document.getElementById('aic-page-vis-preview');
    var visForm = document.getElementById('aic-page-vision-form');
    var visPoints = document.getElementById('aic-page-vis-points');
    var visOut = document.getElementById('aic-page-vis-out');

    if (visFiles && visPreview) {
      visFiles.addEventListener('change', function () {
        visPreview.innerHTML = '';
        Array.prototype.slice.call(visFiles.files || [], 0, 3).forEach(function (f, i) {
          var url = URL.createObjectURL(f);
          var thumb = document.createElement('div');
          thumb.className = 'aic-vis-thumb';
          thumb.innerHTML = '<img src="' + esc(url) + '" alt=""><span>' + (i === 0 ? 'غلاف' : ('صورة ' + (i + 1))) + '</span>';
          visPreview.appendChild(thumb);
        });
      });
    }

    if (visForm && visOut) {
      visForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var files = visFiles ? Array.prototype.slice.call(visFiles.files || [], 0, 3) : [];
        if (!files.length) {
          visOut.hidden = false;
          visOut.innerHTML = '<span style="color:var(--red)">أرفق صورة واحدة على الأقل.</span>';
          return;
        }
        var fd = new FormData();
        fd.append('save_draft', '1');
        fd.append('points', visPoints ? visPoints.value : '');
        files.forEach(function (f) { fd.append('images[]', f); });

        var submitBtn = visForm.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;
        visOut.hidden = false;
        visOut.innerHTML = 'جاري تحليل الصور وصياغة الخبر...';

        postForm('compose_from_media', fd).then(function (res) {
          visOut.innerHTML = '<p><strong>' + esc(res.message || 'تم الحفظ.') + '</strong></p>'
            + (res.link ? '<a class="btn btn-primary btn-sm" href="' + esc(res.link) + '">فتح المسودة في المحرر</a>' : '');
        }).catch(function (err) {
          visOut.innerHTML = '<span style="color:var(--red)">' + esc(err.message) + '</span>';
        }).finally(function () {
          if (submitBtn) submitBtn.disabled = false;
        });
      });
    }

    /* ----------------------------------------------------------
     * 5. التذكيرات والمهام المجدولة
     * ---------------------------------------------------------- */
    var remForm = document.getElementById('aic-rem-form');
    var tasksList = document.getElementById('aic-tasks');

    if (remForm && tasksList) {
      remForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var fd = new FormData(remForm);
        var btn = remForm.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;
        postForm('reminder_add', fd).then(function (res) {
          var empty = tasksList.querySelector('[data-empty]');
          if (empty) empty.remove();
          var title = String(fd.get('title') || '');
          var note = String(fd.get('note') || '');
          var li = document.createElement('li');
          li.setAttribute('data-task-id', String(res.id));
          li.innerHTML = '<button type="button" class="ib" data-task-toggle title="تبديل الإنجاز">✓</button>'
            + '<div class="aic-task-txt"><b>' + esc(title) + '</b><small>' + esc(res.remind_at || '') + (note ? ' — ' + esc(note) : '') + '</small></div>'
            + '<button type="button" class="ib danger" data-task-del title="حذف">✕</button>';
          tasksList.prepend(li);
          remForm.reset();
        }).catch(function (err) {
          alert(err.message);
        }).finally(function () {
          if (btn) btn.disabled = false;
        });
      });

      tasksList.addEventListener('click', function (ev) {
        var tog = ev.target.closest('[data-task-toggle]');
        if (tog) {
          var li = tog.closest('li[data-task-id]');
          if (!li) return;
          postForm('reminder_toggle', { id: li.getAttribute('data-task-id') }).then(function (res) {
            li.classList.toggle('is-done', !!res.is_done);
          }).catch(function (err) { alert(err.message); });
          return;
        }
        var del = ev.target.closest('[data-task-del]');
        if (del) {
          var li2 = del.closest('li[data-task-id]');
          if (!li2) return;
          postForm('reminder_delete', { id: li2.getAttribute('data-task-id') }).then(function () {
            li2.remove();
          }).catch(function (err) { alert(err.message); });
        }
      });
    }

    /* ----------------------------------------------------------
     * 6. التقرير التنفيذي اليومي (صفحة المساعد + ودجت لوحة المعلومات)
     * ---------------------------------------------------------- */
    var genRepBtn = document.getElementById('aic-gen-report');
    var repList = document.getElementById('aic-reports-list');
    if (genRepBtn && repList) {
      genRepBtn.addEventListener('click', function () {
        genRepBtn.disabled = true;
        postForm('daily_report', {}).then(function (res) {
          var det = document.createElement('details');
          det.className = 'aic-rep-item';
          det.open = true;
          det.innerHTML = '<summary><b>' + esc(res.title || '') + '</b><small>الآن</small></summary>'
            + '<div class="aic-rep-body" style="white-space:pre-line">' + esc(res.body || '') + '</div>';
          var empty = repList.querySelector('.muted-center');
          if (empty) empty.remove();
          repList.prepend(det);
        }).catch(function (err) {
          alert(err.message);
        }).finally(function () {
          genRepBtn.disabled = false;
        });
      });
    }

    var dashBriefBtn = document.getElementById('aic-dash-brief');
    var dashBriefOut = document.getElementById('aic-dash-brief-out');
    if (dashBriefBtn && dashBriefOut) {
      dashBriefBtn.addEventListener('click', function () {
        dashBriefBtn.disabled = true;
        dashBriefOut.hidden = false;
        dashBriefOut.innerHTML = 'جاري إعداد التقرير التنفيذي...';
        postForm('daily_report', {}).then(function (res) {
          dashBriefOut.innerHTML = '<h4>' + esc(res.title || '') + '</h4><div style="white-space:pre-line">' + esc(res.body || '') + '</div>';
        }).catch(function (err) {
          dashBriefOut.innerHTML = '<span style="color:var(--red)">' + esc(err.message) + '</span>';
        }).finally(function () {
          dashBriefBtn.disabled = false;
        });
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();