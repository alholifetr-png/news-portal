/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : assets/js/alerts.js
 *  Description : تنبيه الأخبار العاجلة أثناء تصفح الموقع
 *  Version     : 1.10.0 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
/* تنبيه الأخبار العاجلة: استطلاع خفيف أثناء فتح الموقع (ليس إشعاراً خلفياً). */
(function () {
  var cfg = window.__breaking || {}; if (!cfg.url) return;
  var K = 'newsroom_breaking_seen', seen = '';
  try { seen = localStorage.getItem(K) || ''; } catch (e) {}
  var first = seen === '';
  var busy = false;
  function toast(it) {
    var old = document.getElementById('brk-toast'); if (old) old.remove();
    var d = document.createElement('div'); d.id = 'brk-toast'; d.className = 'brk-toast'; d.setAttribute('role', 'alert');
    var a = document.createElement('a'); a.href = it.url; a.textContent = it.title;
    var b = document.createElement('strong'); b.textContent = 'عاجل';
    var x = document.createElement('button'); x.type = 'button'; x.setAttribute('aria-label', 'إغلاق'); x.textContent = '×';
    x.onclick = function () { d.remove(); };
    d.appendChild(b); d.appendChild(a);
    if ('Notification' in window && Notification.permission === 'default') {
      var n = document.createElement('button'); n.type = 'button'; n.className = 'brk-ask'; n.textContent = 'تفعيل إشعارات المتصفح';
      n.onclick = function () { Notification.requestPermission().then(function () { n.remove(); }); };
      d.appendChild(n);
    }
    d.appendChild(x); document.body.appendChild(d);
    setTimeout(function () { if (d.parentNode) d.remove(); }, 20000);
  }
  function check() {
    if (busy || document.hidden) return; busy = true;
    fetch(cfg.url, { credentials: 'omit' }).then(function (r) { return r.json(); }).then(function (j) {
      busy = false;
      var it = j && j.item; if (!it) return;
      var id = String(it.id);
      if (id === seen) return;
      seen = id; try { localStorage.setItem(K, id); } catch (e) {}
      if (first) { first = false; return; } // أول زيارة: نسجّل الأحدث بصمت
      toast(it);
      if ('Notification' in window && Notification.permission === 'granted') {
        try { var nt = new Notification('عاجل', { body: it.title }); nt.onclick = function () { window.focus(); location.href = it.url; }; } catch (e) {}
      }
    }).catch(function () { busy = false; });
  }
  check();
  setInterval(check, Math.max(30, +cfg.poll || 60) * 1000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); });
})();
