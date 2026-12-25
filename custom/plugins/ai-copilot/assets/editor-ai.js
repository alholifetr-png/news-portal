/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : custom/plugins/ai-copilot/assets/editor-ai.js
 *  Description : مساعد التحرير في محرر الخبر
 *  Version     : 2.0.6 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
(function () {
  'use strict';

  var cfg = window.__aiCopilot || null;
  var box = document.querySelector('.aic-box');
  var newsForm = document.getElementById('news-form');
  var edOut = document.getElementById('aic-editor-out');
  if (!cfg || !cfg.endpoint || !box || !newsForm || !edOut) return;

  var titleEl = document.getElementById('title');
  var sumEl = document.getElementById('summary');
  var bodyEl = document.getElementById('body');
  var slugEl = document.getElementById('slug');
  var catEl = newsForm.querySelector('select[name="category_id"]');
  var coverEl = document.getElementById('cover_id');
  var coverBox = document.getElementById('cover-box');
  var clearCoverBtn = document.querySelector('[data-clear-cover]');
  var tagsInput = document.getElementById('tags-input');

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

  function escHtml(s) {
    var d = document.createElement('div');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  function getBodyHtml() {
    var ed = newsForm.querySelector('.ed-area');
    return ed ? ed.innerHTML : (bodyEl ? bodyEl.value : '');
  }

  function setBodyHtml(html) {
    if (bodyEl) bodyEl.value = html;
    var ed = newsForm.querySelector('.ed-area');
    if (ed) ed.innerHTML = html;
    newsForm.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function setBodyFromPlain(plain) {
    var paras = String(plain || '').split(/\n{2,}/).map(function (p) { return p.trim(); }).filter(Boolean);
    var html = paras.map(function (p) {
      return '<p>' + escHtml(p).replace(/\n/g, '<br>') + '</p>';
    }).join('');
    setBodyHtml(html);
  }

  function addTagToChips(tag) {
    tag = String(tag || '').trim();
    if (!tag || !tagsInput) return;
    tagsInput.value = tag;
    tagsInput.dispatchEvent(new Event('blur'));
  }

  function copyText(text, btn) {
    var old = btn.textContent;
    function done() {
      btn.textContent = 'تم النسخ ✓';
      setTimeout(function () { btn.textContent = old; }, 1600);
    }
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done);
    } else {
      var t = document.createElement('textarea');
      t.value = text;
      document.body.appendChild(t);
      t.select();
      try { document.execCommand('copy'); done(); } catch (e) {}
      document.body.removeChild(t);
    }
  }

  function renderListSection(title, items) {
    if (!Array.isArray(items) || !items.length) return;
    var h = document.createElement('h4');
    h.textContent = title;
    edOut.appendChild(h);
    var ul = document.createElement('ul');
    items.forEach(function (item) {
      var li = document.createElement('li');
      li.textContent = item;
      ul.appendChild(li);
    });
    edOut.appendChild(ul);
  }

  /* ---------- معاينة الصور المرفقة في الشريط الجانبي ---------- */
  var visFiles = document.getElementById('aic-vis-files');
  var visPreview = document.getElementById('aic-vis-preview');
  var visPoints = document.getElementById('aic-vis-points');
  if (visFiles && visPreview) {
    visFiles.addEventListener('change', function () {
      visPreview.innerHTML = '';
      var files = Array.prototype.slice.call(visFiles.files || []);
      if (files.length > 3) {
        alert('الحد الأقصى 3 صور؛ سيتم اعتماد أول 3 صور فقط.');
        files = files.slice(0, 3);
      }
      files.forEach(function (f, i) {
        var wrap = document.createElement('div');
        wrap.className = 'aic-vis-thumb';
        var img = document.createElement('img');
        img.alt = '';
        var u = URL.createObjectURL(f);
        img.onload = function () { URL.revokeObjectURL(u); };
        img.src = u;
        var sp = document.createElement('span');
        sp.textContent = i === 0 ? 'غلاف' : 'صورة ' + (i + 1);
        wrap.appendChild(img);
        wrap.appendChild(sp);
        visPreview.appendChild(wrap);
      });
    });
  }

  /* ---------- صياغة الخبر من صور ونقاط داخل المحرر ---------- */
  box.addEventListener('click', function (e) {
    var visBtn = e.target.closest('[data-aic-vision="fill"]');
    if (visBtn) {
      var files = visFiles ? Array.prototype.slice.call(visFiles.files || [], 0, 3) : [];
      if (!files.length) {
        alert('أرفق صورة واحدة على الأقل (حتى 3 صور).');
        return;
      }
      var pts = visPoints ? visPoints.value.trim() : '';
      if (pts.length < 5) {
        alert('اكتب النقاط الأساسية للخبر أولاً.');
        return;
      }
      visBtn.disabled = true;
      visBtn.classList.add('is-busy');
      edOut.hidden = false;
      edOut.textContent = 'جاري رفع الصور وتحليلها بصرياً وصياغة الخبر…';

      var fd = new FormData();
      fd.append('_csrf', csrfToken());
      fd.append('aic_ajax', '1');
      fd.append('op', 'compose_from_media');
      fd.append('save_draft', '0');
      fd.append('points', pts);
      files.forEach(function (f) { fd.append('images[]', f); });

      postFormData(fd).then(function (res) {
        if (res.title && titleEl) titleEl.value = res.title;
        if (res.summary && sumEl) sumEl.value = res.summary;
        if (res.slug && slugEl) slugEl.value = res.slug;
        if (res.category_id && catEl && catEl.querySelector('option[value="' + Number(res.category_id) + '"]')) {
          catEl.value = String(Number(res.category_id));
        }
        if (res.tags) String(res.tags).split(/[,،]+/).forEach(addTagToChips);
        if (res.body_html) setBodyHtml(res.body_html);
        if (res.cover_id && coverEl) {
          coverEl.value = String(res.cover_id);
          if (coverBox && res.cover_thumb) {
            coverBox.innerHTML = '';
            var im = document.createElement('img');
            im.src = res.cover_thumb;
            im.alt = '';
            coverBox.appendChild(im);
          }
          if (clearCoverBtn) clearCoverBtn.hidden = false;
        }
        newsForm.dispatchEvent(new Event('input', { bubbles: true }));
        edOut.innerHTML = '';
        var ok = document.createElement('p');
        ok.textContent = '✓ تم تحليل الصور وتعبئة العنوان والملخص والنص والغلاف والصور والوسوم بنجاح! راجع الخبر ثم انشره.';
        edOut.appendChild(ok);
      }).catch(function (err) {
        edOut.textContent = err.message;
      }).finally(function () {
        visBtn.disabled = false;
        visBtn.classList.remove('is-busy');
      });
      return;
    }

    var btn = e.target.closest('[data-aic-op]');
    if (!btn) return;
    var op = btn.getAttribute('data-aic-op');
    var payload = {
      news_id: box.getAttribute('data-news-id') || 0,
      title: titleEl ? titleEl.value : '',
      body: getBodyHtml(),
      category_id: catEl ? catEl.value : 0,
      cover_id: coverEl ? coverEl.value : 0
    };
    if (op === 'rewrite') {
      var rw = document.getElementById('aic-rw-style');
      payload.style = rw ? rw.value : 'news';
    }
    if (op === 'translate_draft') {
      var tl = document.getElementById('aic-tr-lang');
      payload.lang = tl ? tl.value : 'en';
    }

    btn.disabled = true;
    btn.classList.add('is-busy');
    edOut.hidden = false;
    edOut.textContent = 'جاري المعالجة…';

    postOp(op, payload).then(function (res) {
      edOut.innerHTML = '';

      if (op === 'duplicate_check') {
        var matches = Array.isArray(res.matches) ? res.matches : [];
        if (!matches.length) {
          var ok = document.createElement('p');
          ok.textContent = '✓ العنوان فريد، لا توجد أخبار مشابهة في آخر 120 خبراً.';
          edOut.appendChild(ok);
          return;
        }
        var h = document.createElement('h4');
        h.textContent = 'أخبار مشابهة قد تكون مكررة:';
        edOut.appendChild(h);
        matches.forEach(function (m) {
          var row = document.createElement('div');
          row.className = 'aic-dup-item';
          var a = document.createElement('a');
          a.href = m.url;
          a.target = '_blank';
          a.rel = 'noopener';
          a.textContent = m.title;
          var sp = document.createElement('span');
          sp.className = 'badge b-amber';
          sp.textContent = m.score + '% · ' + m.status;
          row.appendChild(a);
          row.appendChild(sp);
          edOut.appendChild(row);
        });
        return;
      }

      if (op === 'proofread') {
        var d = res.data || {};
        renderListSection('نتائج التدقيق الإملائي والنحوي:', d.issues);
        if (!Array.isArray(d.issues) || !d.issues.length) {
          var cleanP = document.createElement('p');
          cleanP.textContent = '✓ النص سليم لغوياً.';
          edOut.appendChild(cleanP);
        }
        if (d.corrected_title || d.corrected_body) {
          var applyBtn = document.createElement('button');
          applyBtn.type = 'button';
          applyBtn.className = 'btn btn-primary btn-sm';
          applyBtn.textContent = 'تطبيق النص المصحح في المحرر';
          applyBtn.onclick = function () {
            if (d.corrected_title && titleEl) titleEl.value = d.corrected_title;
            if (d.corrected_body) setBodyFromPlain(d.corrected_body);
            applyBtn.textContent = 'تم التطبيق ✓';
          };
          edOut.appendChild(applyBtn);
        }
        return;
      }

      if (op === 'audit') {
        var au = res.data || {};
        var sc = Number(au.score || 0);
        var sb = document.createElement('div');
        sb.className = 'aic-score-box';
        var num = document.createElement('div');
        num.className = 'aic-score-num' + (sc < 60 ? ' is-low' : (sc < 80 ? ' is-mid' : ''));
        num.textContent = sc + '%';
        var txt = document.createElement('div');
        var v = document.createElement('strong');
        v.textContent = au.verdict || '';
        txt.appendChild(v);
        sb.appendChild(num);
        sb.appendChild(txt);
        edOut.appendChild(sb);
        renderListSection('نقاط القوة:', au.strengths);
        renderListSection('عناصر ناقصة:', au.missing);
        renderListSection('توصيات التحسين:', au.tips);
        return;
      }

      if (op === 'rewrite') {
        var rwData = res.data || {};
        if (rwData.rewritten_title) {
          var ht = document.createElement('h4');
          ht.textContent = 'العنوان المقترح:';
          var pt = document.createElement('p');
          pt.textContent = rwData.rewritten_title;
          edOut.appendChild(ht);
          edOut.appendChild(pt);
        }
        if (rwData.rewritten_body) {
          var hb = document.createElement('h4');
          hb.textContent = 'الصياغة الجديدة:';
          var pb = document.createElement('p');
          pb.style.whiteSpace = 'pre-line';
          pb.textContent = rwData.rewritten_body;
          edOut.appendChild(hb);
          edOut.appendChild(pb);
        }
        var applyRw = document.createElement('button');
        applyRw.type = 'button';
        applyRw.className = 'btn btn-primary btn-sm';
        applyRw.textContent = 'اعتماد الصياغة في المحرر';
        applyRw.onclick = function () {
          if (rwData.rewritten_title && titleEl) titleEl.value = rwData.rewritten_title;
          if (rwData.rewritten_body) setBodyFromPlain(rwData.rewritten_body);
          applyRw.textContent = 'تم الاعتماد ✓';
        };
        edOut.appendChild(applyRw);
        return;
      }

      if (op === 'seo') {
        var s = res.data || {};
        var hT = document.createElement('h4');
        hT.textContent = 'عناوين SEO مقترحة (اضغط لاختيار عنوان):';
        edOut.appendChild(hT);
        (Array.isArray(s.titles) ? s.titles : []).forEach(function (t) {
          var ch = document.createElement('button');
          ch.type = 'button';
          ch.className = 'aic-choice';
          ch.textContent = t;
          ch.onclick = function () {
            if (titleEl) {
              titleEl.value = t;
              titleEl.dispatchEvent(new Event('input', { bubbles: true }));
            }
          };
          edOut.appendChild(ch);
        });
        if (s.summary) {
          var hS = document.createElement('h4');
          hS.textContent = 'الملخص المقترح:';
          var pS = document.createElement('p');
          pS.textContent = s.summary;
          edOut.appendChild(hS);
          edOut.appendChild(pS);
        }
        var apAll = document.createElement('button');
        apAll.type = 'button';
        apAll.className = 'btn btn-primary btn-sm';
        apAll.textContent = 'تعبئة الملخص والرابط والوسوم والتصنيف';
        apAll.onclick = function () {
          if (s.summary && sumEl) sumEl.value = s.summary;
          if (s.slug && slugEl) slugEl.value = s.slug;
          if (s.suggested_category_id && catEl && catEl.querySelector('option[value="' + Number(s.suggested_category_id) + '"]')) {
            catEl.value = String(Number(s.suggested_category_id));
          }
          if (s.tags) String(s.tags).split(/[,،]+/).forEach(addTagToChips);
          newsForm.dispatchEvent(new Event('input', { bubbles: true }));
          apAll.textContent = 'تمت التعبئة ✓';
        };
        edOut.appendChild(apAll);
        return;
      }

      if (op === 'social') {
        var soc = res.data || {};
        [['x', 'إكس (X)'], ['telegram', 'تيليجرام'], ['facebook', 'فيسبوك'], ['instagram', 'إنستغرام']].forEach(function (pair) {
          if (!soc[pair[0]]) return;
          var card = document.createElement('div');
          card.className = 'aic-social-card';
          var st = document.createElement('strong');
          st.textContent = pair[1];
          var p = document.createElement('p');
          p.textContent = soc[pair[0]];
          var cp = document.createElement('button');
          cp.type = 'button';
          cp.className = 'btn btn-ghost btn-sm';
          cp.textContent = 'نسخ';
          cp.onclick = function () { copyText(soc[pair[0]], cp); };
          card.appendChild(st);
          card.appendChild(p);
          card.appendChild(cp);
          edOut.appendChild(card);
        });
        return;
      }

      if (op === 'translate_draft') {
        var mp = document.createElement('p');
        mp.textContent = res.message || 'تم الحفظ.';
        edOut.appendChild(mp);
        if (res.link) {
          var lk = document.createElement('a');
          lk.className = 'btn btn-primary btn-sm';
          lk.href = res.link;
          lk.textContent = 'فتح المسودة المترجمة';
          edOut.appendChild(lk);
        }
      }
    }).catch(function (err) {
      edOut.textContent = err.message;
    }).finally(function () {
      btn.disabled = false;
      btn.classList.remove('is-busy');
    });
  });
})();