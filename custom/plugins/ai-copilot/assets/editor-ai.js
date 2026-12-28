/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : custom/plugins/ai-copilot/assets/editor-ai.js
 *  Description : أدوات التحرير الذكية والمتقدمة في محرر الخبر
 *  Version     : 2.3.0
 * ==============================================================
 */
(function () {
  'use strict';

  function boot() {
    var box = document.querySelector('.aic-box[data-news-id]');
    var cfg = window.__aiCopilot || null;
    if (!box || !cfg || !cfg.endpoint) return;

    var out = document.getElementById('aic-editor-out');
    var proOut = document.getElementById('aic-pro-editor-out');
    var visFiles = document.getElementById('aic-vis-files');
    var visPreview = document.getElementById('aic-vis-preview');
    var visPoints = document.getElementById('aic-vis-points');

    function esc(s) {
      return String(s == null ? '' : s)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    /* المحددات بالأولوية: المعرّف أولاً، حتى لا يلتقط حقلاً يحمل الاسم نفسه في نموذج آخر */
    function el(sel) {
      var parts = sel.split(', ');
      for (var i = 0; i < parts.length; i++) {
        var found = document.querySelector(parts[i]);
        if (found) return found;
      }
      return null;
    }

    function getFields() {
      var titleEl = el('#title, input[name="title"]');
      var sumEl = el('#summary, textarea[name="summary"]');
      var catEl = el('#category_id, select[name="category_id"]');
      var covEl = el('#cover_id, input[name="cover_id"]');
      return {
        news_id: box.getAttribute('data-news-id') || '0',
        title: titleEl ? titleEl.value : '',
        summary: sumEl ? sumEl.value : '',
        body: getBody(),
        category_id: catEl ? catEl.value : '',
        cover_id: covEl ? covEl.value : ''
      };
    }

    var SEL = {
      title: '#title, input[name="title"]',
      summary: '#summary, textarea[name="summary"]',
      slug: '#slug, input[name="slug"]',
      tags: '#tags, input[name="tags"]',
      category_id: '#category_id, select[name="category_id"]',
      cover_id: '#cover_id, input[name="cover_id"]'
    };
    var history = [];
    var undoBtn = document.getElementById('aic-undo');

    function editor() {
      var ed = window.tinymce ? (window.tinymce.get('body') || window.tinymce.activeEditor) : null;
      return ed && typeof ed.getContent === 'function' ? ed : null;
    }

    function getBody() {
      var ed = editor();
      if (ed) return ed.getContent();
      var b = el('#body, textarea[name="body"]');
      return b ? b.value : '';
    }

    function writeBody(html) {
      var ed = editor();
      if (ed) {
        ed.setContent(html);
        if (ed.save) ed.save();
        return true;
      }
      var b = el('#body, textarea[name="body"]');
      if (!b) return false;
      b.value = html;
      b.dispatchEvent(new Event('input', { bubbles: true }));
      return true;
    }

    /* لقطة قبل أي تعديل حتى يمكن التراجع */
    function snapshot() {
      var snap = { body: getBody(), fields: {} };
      Object.keys(SEL).forEach(function (k) {
        var f = el(SEL[k]);
        if (f) snap.fields[k] = f.value;
      });
      history.push(snap);
      if (history.length > 10) history.shift();
      if (undoBtn) undoBtn.hidden = false;
    }

    function setField(key, val) {
      var f = el(SEL[key]);
      if (!f || !val) return;
      if (key === 'category_id' && !f.querySelector('option[value="' + Number(val) + '"]')) return;
      f.value = String(val);
      f.dispatchEvent(new Event('input', { bubbles: true }));
      f.dispatchEvent(new Event('change', { bubbles: true }));
    }

    if (undoBtn) {
      undoBtn.addEventListener('click', function () {
        var snap = history.pop();
        if (!snap) return;
        writeBody(snap.body);
        Object.keys(snap.fields).forEach(function (k) {
          var f = el(SEL[k]);
          if (f) f.value = snap.fields[k];
        });
        undoBtn.hidden = !history.length;
      });
    }

    function setTitle(val) { setField('title', val); }
    function setSummary(val) { setField('summary', val); }
    function setSlug(val) { setField('slug', val); }
    function setTags(val) { setField('tags', val); }
    function setCategory(id) { setField('category_id', id); }

    function setBodyHtml(html) {
      snapshot();
      return writeBody(html);
    }

    /* استبدال النص كاملاً مع الإبقاء على الصور والفيديو والجداول؛ الروابط النصية تحتاج تأكيداً */
    function replaceBodyKeepingMedia(html) {
      var doc = new DOMParser().parseFromString(getBody(), 'text/html');
      var sel = 'figure, img, iframe, video, audio, table';
      var media = Array.prototype.filter.call(doc.body.querySelectorAll(sel), function (n) {
        return !n.parentElement.closest(sel);
      });
      var links = Array.prototype.filter.call(doc.body.querySelectorAll('a[href]'), function (a) {
        return !a.closest(sel);
      }).length;
      if (links && !window.confirm('النص الحالي فيه ' + links + ' رابط سيُزال مع الصياغة الجديدة. هل تتابع؟')) return false;
      return setBodyHtml(html + media.map(function (n) { return n.outerHTML; }).join(''));
    }

    /* تصحيحات موضعية داخل العقد النصية فقط: لا تمس الوسوم ولا الروابط ولا الصور */
    function applyFixes(fixes) {
      snapshot();
      var html = getBody();
      var isHtml = /<[a-z!\/]/i.test(html);
      var doc = isHtml ? new DOMParser().parseFromString(html, 'text/html') : null;
      var nodes = [];
      if (doc) {
        var walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT);
        while (walker.nextNode()) nodes.push(walker.currentNode);
      }
      var titleEl = el(SEL.title);
      var title = titleEl ? titleEl.value : '';
      var missed = 0;
      fixes.forEach(function (fx) {
        var hit = false;
        if (title.indexOf(fx.from) !== -1) {
          title = title.split(fx.from).join(fx.to);
          hit = true;
        }
        if (doc) {
          nodes.forEach(function (n) {
            var t = n.nodeValue.replace(/\u00a0/g, ' ');
            if (t.indexOf(fx.from) !== -1) {
              n.nodeValue = t.split(fx.from).join(fx.to);
              hit = true;
            }
          });
        } else if (html.indexOf(fx.from) !== -1) {
          html = html.split(fx.from).join(fx.to);
          hit = true;
        }
        if (!hit) missed++;
      });
      writeBody(doc ? doc.body.innerHTML : html);
      if (titleEl) setTitle(title);
      return missed;
    }

    function list(title, items) {
      return Array.isArray(items) && items.length
        ? '<h4>' + esc(title) + '</h4><ul>' + items.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>'
        : '';
    }

    function fixesHtml(fixes) {
      if (!fixes.length) return '<p>لا توجد أخطاء تحتاج استبدالاً.</p>';
      return '<h4>تصحيحات مقترحة (' + fixes.length + ')</h4>' + fixes.map(function (f, i) {
        return '<label class="aic-fix"><input type="checkbox" checked data-aic-fix="' + i + '"><span><del>' + esc(f.from) + '</del> ← <ins>' + esc(f.to) + '</ins>'
          + (f.count > 1 ? ' <small>×' + Number(f.count) + '</small>' : '')
          + (f.reason ? '<small class="aic-fix-why">' + esc(f.reason) + '</small>' : '') + '</span></label>';
      }).join('') + '<button type="button" class="btn btn-primary btn-sm btn-block" data-aic-apply-fixes>تطبيق المحدد</button>';
    }

    function bindFixes(fixes) {
      var btn = out.querySelector('[data-aic-apply-fixes]');
      if (!btn) return;
      btn.addEventListener('click', function () {
        var chosen = Array.prototype.map.call(out.querySelectorAll('[data-aic-fix]:checked'), function (c) {
          return fixes[Number(c.getAttribute('data-aic-fix'))];
        });
        if (!chosen.length) return;
        var missed = applyFixes(chosen);
        btn.textContent = 'طُبّق ' + (chosen.length - missed) + (missed ? ' — تعذّر ' + missed + ' (صحّحها يدوياً)' : ' ✓');
        btn.disabled = true;
      });
    }

    function appendToEditorBody(html) {
      snapshot();
      var ed = editor();
      if (ed && typeof ed.insertContent === 'function') {
        ed.insertContent(html);
        if (ed.save) ed.save();
        return true;
      }
      return writeBody((getBody() ? getBody() + '\n' : '') + html);
    }

    function textToParagraphsHtml(txt) {
      return String(txt || '').split(/\n{2,}/).map(function (p) {
        return p.trim() ? '<p>' + esc(p.trim()).replace(/\n/g, '<br>') + '</p>' : '';
      }).join('');
    }

    function postOp(op, payload) {
      var fd = new FormData();
      fd.append(cfg.csrfField || '_csrf', cfg.csrf || '');
      fd.append('aic_ajax', '1');
      fd.append('op', op);
      if (payload instanceof FormData) {
        payload.forEach(function (v, k) { fd.append(k, v); });
      } else if (payload && typeof payload === 'object') {
        Object.keys(payload).forEach(function (k) {
          if (payload[k] !== undefined && payload[k] !== null) fd.append(k, String(payload[k]));
        });
      }
      return fetch(cfg.endpoint, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
      }).then(function (r) {
        return r.json().catch(function () {
          throw new Error('استجابة غير صالحة من الخادم.');
        }).then(function (j) {
          if (!r.ok || !j.ok) throw new Error(j.error || 'تعذّر تنفيذ الطلب.');
          return j;
        });
      });
    }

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

    box.addEventListener('click', function (ev) {
      var visBtn = ev.target.closest('[data-aic-vision="fill"]');
      if (visBtn && out) {
        var files = visFiles ? Array.prototype.slice.call(visFiles.files || [], 0, 3) : [];
        if (!files.length) {
          out.hidden = false;
          out.innerHTML = '<span style="color:var(--red)">أرفق صورة واحدة على الأقل.</span>';
          return;
        }
        var fd = new FormData();
        fd.append('save_draft', '0');
        fd.append('points', visPoints ? visPoints.value : '');
        files.forEach(function (f) { fd.append('images[]', f); });

        visBtn.disabled = true;
        out.hidden = false;
        out.innerHTML = 'جاري تحليل الصور وصياغة الخبر...';
        postOp('compose_from_media', fd).then(function (res) {
          snapshot();
          if (res.title) setTitle(res.title);
          if (res.summary) setSummary(res.summary);
          if (res.slug) setSlug(res.slug);
          if (res.tags) setTags(res.tags);
          if (res.category_id) setCategory(res.category_id);
          if (res.body_html) writeBody(res.body_html);
          setField('cover_id', res.cover_id);
          out.innerHTML = '<strong>تمت تعبئة حقول الخبر والصور بنجاح ✓</strong>';
        }).catch(function (err) {
          out.innerHTML = '<span style="color:var(--red)">' + esc(err.message) + '</span>';
        }).finally(function () {
          visBtn.disabled = false;
        });
        return;
      }

      var proBtn = ev.target.closest('[data-aic-pro-op]');
      if (proBtn && proOut) {
        var proOp = proBtn.getAttribute('data-aic-pro-op');
        var proVals = getFields();
        proBtn.disabled = true;
        proOut.hidden = false;
        proOut.innerHTML = 'جاري التحليل بالذكاء الاصطناعي...';

        postOp(proOp, proVals).then(function (res) {
          if (proOp === 'structure_enhance') {
            var d = res.data || {};
            var sc = Number(d.readability_score || 0);
            var scCls = sc < 55 ? 'is-low' : (sc < 75 ? 'is-mid' : '');
            var h = '<div class="aic-score-box">'
              + '<div class="aic-score-num ' + scCls + '">' + esc(sc) + '</div>'
              + '<div><strong>قابلية القراءة والهيكلة</strong><br><small>' + esc(d.word_count || 0) + ' كلمة • ~' + esc(d.reading_minutes || 1) + ' دقيقة قراءة</small></div>'
              + '</div>';
            if (Array.isArray(d.highlights) && d.highlights.length) {
              h += '<h4>أبرز ما جاء في الخبر</h4><ul>' + d.highlights.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>';
            }
            if (Array.isArray(d.notes) && d.notes.length) {
              h += '<h4>توصيات التحسين</h4><ul>' + d.notes.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>';
            }
            if (d.structured_html) {
              h += '<button type="button" class="btn btn-primary btn-sm btn-block" id="aic-apply-structure">تطبيق الهيكلة والعناوين الفرعية في المحرر</button>';
            }
            proOut.innerHTML = h;
            var applyBtn = document.getElementById('aic-apply-structure');
            if (applyBtn) {
              applyBtn.addEventListener('click', function () {
                if (replaceBodyKeepingMedia(d.structured_html)) {
                  applyBtn.textContent = 'تم التطبيق في المحرر ✓';
                  applyBtn.disabled = true;
                }
              });
            }
          } else if (proOp === 'fact_check') {
            var fck = res.data || {};
            var ws = fck.five_ws || {};
            var h2 = '<h4>الحكم التحريري (' + esc(fck.readiness || '') + ')</h4><p>' + esc(fck.verdict || '') + '</p>';
            h2 += '<div class="aic-5ws-grid">'
              + '<div class="aic-5ws-item"><b>من (Who)</b>' + esc(ws.who || '-') + '</div>'
              + '<div class="aic-5ws-item"><b>ماذا (What)</b>' + esc(ws.what || '-') + '</div>'
              + '<div class="aic-5ws-item"><b>متى (When)</b>' + esc(ws.when || '-') + '</div>'
              + '<div class="aic-5ws-item"><b>أين (Where)</b>' + esc(ws.where || '-') + '</div>'
              + '<div class="aic-5ws-item" style="grid-column:1/-1"><b>لماذا/كيف (Why)</b>' + esc(ws.why || '-') + '</div>'
              + '</div>';
            if (Array.isArray(fck.warnings) && fck.warnings.length) {
              h2 += '<h4>تنبيهات الاتساق والموضوعية</h4><ul>' + fck.warnings.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>';
            }
            if (Array.isArray(fck.checks_needed) && fck.checks_needed.length) {
              h2 += '<h4>نقاط يوصى بمراجعتها</h4><ul>' + fck.checks_needed.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>';
            }
            proOut.innerHTML = h2;
          } else if (proOp === 'internal_links') {
            var links = res.links || [];
            if (!links.length) {
              proOut.innerHTML = '<p>لم يُعثر على أخبار منشورة مطابقة في الأرشيف حالياً.</p>';
            } else {
              proOut.innerHTML = '<h4>روابط داخلية مقترحة (' + links.length + ')</h4>' + links.map(function (lk, idx) {
                return '<div class="aic-link-item">'
                  + '<a href="' + esc(lk.url) + '" target="_blank" rel="noopener">' + esc(lk.title) + '</a>'
                  + '<small>' + esc(lk.category || '') + ' • ' + esc(lk.date || '') + '</small>'
                  + '<div class="aic-link-acts">'
                  + '<button type="button" class="btn btn-soft btn-sm" data-aic-insert-link="' + idx + '">إدراج في النص</button>'
                  + '<button type="button" class="btn btn-ghost btn-sm" data-aic-copy-url="' + esc(lk.url) + '">نسخ الرابط</button>'
                  + '</div></div>';
              }).join('');
              proOut.querySelectorAll('[data-aic-insert-link]').forEach(function (ib) {
                ib.addEventListener('click', function () {
                  var item = links[Number(ib.getAttribute('data-aic-insert-link'))];
                  if (item) {
                    appendToEditorBody('<p>اقرأ أيضاً: <a href="' + esc(item.url) + '">' + esc(item.title) + '</a></p>');
                    ib.textContent = 'أُدرج ✓';
                    ib.disabled = true;
                  }
                });
              });
              proOut.querySelectorAll('[data-aic-copy-url]').forEach(function (cb) {
                cb.addEventListener('click', function () {
                  var u = cb.getAttribute('data-aic-copy-url') || '';
                  if (navigator.clipboard && u) {
                    navigator.clipboard.writeText(u).then(function () { cb.textContent = 'تم النسخ ✓'; });
                  }
                });
              });
            }
          }
        }).catch(function (err) {
          proOut.innerHTML = '<span style="color:var(--red)">' + esc(err.message) + '</span>';
        }).finally(function () {
          proBtn.disabled = false;
        });
        return;
      }

      var opBtn = ev.target.closest('[data-aic-op]');
      if (!opBtn || !out) return;

      var op = opBtn.getAttribute('data-aic-op');
      var fields = getFields();
      if (op === 'rewrite') {
        var rw = document.getElementById('aic-rw-style');
        fields.style = rw ? rw.value : 'news';
      }
      if (op === 'translate_draft') {
        var tr = document.getElementById('aic-tr-lang');
        fields.lang = tr ? tr.value : 'en';
      }

      opBtn.disabled = true;
      out.hidden = false;
      out.innerHTML = 'جاري المعالجة بالذكاء الاصطناعي...';

      postOp(op, fields).then(function (res) {
        if (op === 'duplicate_check') {
          var m = res.matches || [];
          out.innerHTML = m.length
            ? '<h4>أخبار مشابهة محتملة</h4>' + m.map(function (x) {
              return '<div class="aic-dup-item"><a href="' + esc(x.url) + '">' + esc(x.title) + '</a><span>' + esc(x.score) + '% • ' + esc(x.status) + '</span></div>';
            }).join('')
            : '<p>لم يُعثر على أخبار مكررة أو متشابهة.</p>';
        } else if (op === 'proofread') {
          var d = res.data || {};
          var fixes = d.fixes || [];
          out.innerHTML = fixesHtml(fixes) + list('ملاحظات أسلوبية', d.notes)
            + (d.partial ? '<p>فُحص الجزء الأول من النص فقط لطوله.</p>' : '');
          bindFixes(fixes);
        } else if (op === 'prepublish') {
          var p = res.data || {};
          var seo = p.seo || {};
          var ready = !(p.blockers || []).length;
          var cls = p.score < 55 ? 'is-low' : (p.score < 75 ? 'is-mid' : '');
          out.innerHTML = '<div class="aic-score-box"><div class="aic-score-num ' + cls + '">' + Number(p.score || 0) + '</div><div><strong>'
            + (ready ? 'لا موانع للنشر' : 'يحتاج معالجة قبل النشر') + '</strong><br><small>' + esc(p.verdict || '') + '</small></div></div>'
            + list('موانع النشر', p.blockers) + list('تحسينات مقترحة', p.warnings)
            + fixesHtml(p.fixes || [])
            + (seo.title || seo.summary ? '<h4>باقة SEO</h4><p>' + esc(seo.title || '') + '</p><p>' + esc(seo.summary || '') + '</p><p>' + esc(seo.tags || '') + '</p>'
              + '<button type="button" class="btn btn-soft btn-sm btn-block" data-aic-apply-pkg>تطبيق باقة SEO</button>' : '');
          bindFixes(p.fixes || []);
          var pkg = out.querySelector('[data-aic-apply-pkg]');
          if (pkg) pkg.addEventListener('click', function () {
            snapshot();
            setTitle(seo.title);
            setSummary(seo.summary);
            setSlug(seo.slug);
            setTags(seo.tags);
            setCategory(seo.suggested_category_id);
            pkg.textContent = 'تم التطبيق ✓';
            pkg.disabled = true;
          });
        } else if (op === 'audit') {
          var ad = res.data || {};
          var sc = Number(ad.score || 0);
          var scCls = sc < 55 ? 'is-low' : (sc < 75 ? 'is-mid' : '');
          var h = '<div class="aic-score-box"><div class="aic-score-num ' + scCls + '">' + esc(sc) + '</div><div><strong>تقييم الجودة</strong><br><small>' + esc(ad.verdict || '') + '</small></div></div>';
          if (Array.isArray(ad.strengths) && ad.strengths.length) h += '<h4>نقاط القوة</h4><ul>' + ad.strengths.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>';
          if (Array.isArray(ad.missing) && ad.missing.length) h += '<h4>نواقص</h4><ul>' + ad.missing.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>';
          if (Array.isArray(ad.tips) && ad.tips.length) h += '<h4>توصيات قبل النشر</h4><ul>' + ad.tips.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>';
          out.innerHTML = h;
        } else if (op === 'rewrite') {
          var rd = res.data || {};
          out.innerHTML = '<h4>العنوان المقترح</h4><p>' + esc(rd.rewritten_title || '') + '</p>'
            + '<h4>النص المعاد صياغته</h4><p style="white-space:pre-line">' + esc(rd.rewritten_body || '') + '</p>'
            + '<button type="button" class="btn btn-primary btn-sm btn-block" id="aic-apply-rw">اعتماد الصياغة الجديدة</button>';
          document.getElementById('aic-apply-rw').addEventListener('click', function () {
            if (rd.rewritten_body && !replaceBodyKeepingMedia(textToParagraphsHtml(rd.rewritten_body))) return;
            if (!rd.rewritten_body) snapshot();
            setTitle(rd.rewritten_title);
            this.textContent = 'تم الاعتماد ✓';
            this.disabled = true;
          });
        } else if (op === 'seo') {
          var sd = res.data || {};
          var sh = '<h4>عناوين مقترحة (انقر للاعتماد)</h4>' + (sd.titles || []).map(function (t) {
            return '<button type="button" class="aic-choice" data-pick-title="' + esc(t) + '">' + esc(t) + '</button>';
          }).join('');
          sh += '<h4>الملخص</h4><p>' + esc(sd.summary || '') + '</p>';
          sh += '<h4>الوسوم</h4><p>' + esc(sd.tags || '') + '</p>';
          sh += '<button type="button" class="btn btn-primary btn-sm btn-block" id="aic-apply-seo">تطبيق باقة SEO كاملة</button>';
          out.innerHTML = sh;
          out.querySelectorAll('[data-pick-title]').forEach(function (b) {
            b.addEventListener('click', function () { snapshot(); setTitle(b.getAttribute('data-pick-title')); });
          });
          document.getElementById('aic-apply-seo').addEventListener('click', function () {
            snapshot();
            if (sd.titles && sd.titles[0]) setTitle(sd.titles[0]);
            if (sd.summary) setSummary(sd.summary);
            if (sd.slug) setSlug(sd.slug);
            if (sd.tags) setTags(sd.tags);
            if (sd.suggested_category_id) setCategory(sd.suggested_category_id);
            this.textContent = 'تم تطبيق SEO ✓';
            this.disabled = true;
          });
        } else if (op === 'social') {
          var soc = res.data || {};
          var names = { x: 'منصة إكس (X)', telegram: 'تيليجرام', facebook: 'فيسبوك', instagram: 'إنستغرام' };
          out.innerHTML = Object.keys(names).map(function (k) {
            var txt = soc[k] || '';
            return '<div class="aic-social-card"><strong>' + names[k] + '</strong><p>' + esc(txt) + '</p>'
              + '<button type="button" class="btn btn-ghost btn-sm" data-copy-soc="' + esc(txt) + '">نسخ النص</button></div>';
          }).join('');
          out.querySelectorAll('[data-copy-soc]').forEach(function (cb) {
            cb.addEventListener('click', function () {
              var t = cb.getAttribute('data-copy-soc') || '';
              if (navigator.clipboard) navigator.clipboard.writeText(t).then(function () { cb.textContent = 'تم النسخ ✓'; });
            });
          });
        } else if (op === 'translate_draft') {
          out.innerHTML = '<p><strong>' + esc(res.message || 'تمت الترجمة.') + '</strong></p>'
            + (res.link ? '<a class="btn btn-primary btn-sm" href="' + esc(res.link) + '">فتح المسودة المترجمة</a>' : '');
        }
      }).catch(function (err) {
        out.innerHTML = '<span style="color:var(--red)">' + esc(err.message) + '</span>';
      }).finally(function () {
        opBtn.disabled = false;
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();