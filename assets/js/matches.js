(function () {
  var root = document.getElementById('matches-center');
  if (!root) return;

  var apiUrl = root.getAttribute('data-api') || 'api_matches.php';
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var liveBadge = document.getElementById('mc-live-badge');
  var syncLabel = document.getElementById('mc-sync-label');
  var tabsWrap = document.getElementById('mc-tabs');
  var heroBox = document.getElementById('mc-hero-box');
  var gridBox = document.getElementById('mc-grid');
  var modal = document.getElementById('mc-events-modal');
  var modalTitle = document.getElementById('mc-modal-title');
  var modalTabs = document.getElementById('mc-modal-tabs');
  var modalBody = document.getElementById('mc-modal-body');
  var modalClose = document.getElementById('mc-modal-close');
  var stWidget = document.getElementById('mc-standings-widget');
  var stBox = document.getElementById('mc-standings-box');

  var state = { data: null, tab: 'month', timer: null, poll: null, modalData: null, mtab: 'events', modalMatch: null };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function isAhli(name, flag) {
    if (flag) return true;
    var n = String(name || '');
    return false;
  }

  function crestHtml(name, logo, flag) {
    var ahli = isAhli(name, flag);
    var cls = 'mc-crest' + (ahli ? ' is-ahli' : '');
    var abbr = esc(String(name || 'نادي').trim().slice(0, 3));
    if (logo) {
      return '<span class="' + cls + '"><img src="' + esc(logo) + '" alt="' + esc(name) + '" loading="lazy" decoding="async" width="28" height="28" onerror="this.remove()"><span class="mc-crest-fb">' + abbr + '</span></span>';
    }
    return '<span class="' + cls + '"><span class="mc-crest-fb">' + abbr + '</span></span>';
  }

  function resultBadge(m) {
    if (!m.ahli_result) return '';
    var map = { win: ['mc-res-win', 'فوز أهلاوي'], draw: ['mc-res-draw', 'تعادل'], loss: ['mc-res-loss', 'خسارة'] };
    var item = map[m.ahli_result];
    return item ? '<span class="mc-res-pill ' + item[0] + '">' + item[1] + '</span>' : '';
  }

  function renderMatchup(m, showScore) {
    var hasScore = showScore && m.home_goals !== null && m.away_goals !== null;
    var center = hasScore
      ? '<div class="mc-score-pill"><b>' + esc(m.home_goals) + '</b><span class="sep">-</span><b>' + esc(m.away_goals) + '</b></div>'
      : '<div class="mc-vs-pill">' + esc(m.time_tbd ? 'يُحدد' : m.time_ar) + '</div>';
    return '<div class="mc-matchup"><div class="mc-side">' + crestHtml(m.home_name, m.home_logo, m.is_ahli_home) + '<span class="mc-tname">' + esc(m.home_name) + '</span></div>' + center + '<div class="mc-side is-away">' + crestHtml(m.away_name, m.away_logo, m.is_ahli_away) + '<span class="mc-tname">' + esc(m.away_name) + '</span></div></div>';
  }

  function renderPoll(m) {
    var v = m.votes || { home: 0, draw: 0, away: 0, total: 0, user_pick: '' };
    var pct = function (n) { return v.total ? Math.round((n / v.total) * 100) + '%' : '0%'; };
    var dis = v.user_pick ? ' disabled' : '';
    return '<div class="mc-poll" id="mc-poll-box">' +
      '<div class="mc-poll-title"><span>توقّع نتيجة المباراة</span><span>' + (v.total ? esc(v.total) + ' صوت' : 'كن أول من يصوت') + '</span></div>' +
      '<div class="mc-poll-btns">' +
        '<button type="button" class="mc-poll-btn' + (v.user_pick === 'home' ? ' is-picked' : '') + '" data-vote-mid="' + esc(m.id) + '" data-vote-pick="home"' + dis + '>فوز ' + esc(m.home_name) + (v.total ? '<small>' + pct(v.home) + '</small>' : '') + '</button>' +
        '<button type="button" class="mc-poll-btn' + (v.user_pick === 'draw' ? ' is-picked' : '') + '" data-vote-mid="' + esc(m.id) + '" data-vote-pick="draw"' + dis + '>تعادل' + (v.total ? '<small>' + pct(v.draw) + '</small>' : '') + '</button>' +
        '<button type="button" class="mc-poll-btn' + (v.user_pick === 'away' ? ' is-picked' : '') + '" data-vote-mid="' + esc(m.id) + '" data-vote-pick="away"' + dis + '>فوز ' + esc(m.away_name) + (v.total ? '<small>' + pct(v.away) + '</small>' : '') + '</button>' +
      '</div></div>';
  }

  function startCountdown(targetTs) {
    if (state.timer) { clearInterval(state.timer); state.timer = null; }
    var el = document.getElementById('mc-countdown');
    if (!el || !targetTs) return;
    function tick() {
      var diff = Math.max(0, targetTs - Math.floor(Date.now() / 1000));
      if (diff <= 0) { el.innerHTML = '<span class="mc-cd-live">اقتربت صافرة البداية</span>'; clearInterval(state.timer); return; }
      var d = Math.floor(diff / 86400), h = Math.floor((diff % 86400) / 3600), m = Math.floor((diff % 3600) / 60), s = diff % 60;
      var pad = function (n) { return n < 10 ? '0' + n : String(n); };
      el.innerHTML = '<span class="mc-cd-box"><b>' + d + '</b><small>يوم</small></span><span class="mc-cd-box"><b>' + pad(h) + '</b><small>ساعة</small></span><span class="mc-cd-box"><b>' + pad(m) + '</b><small>دقيقة</small></span><span class="mc-cd-box"><b>' + pad(s) + '</b><small>ثانية</small></span>';
    }
    tick();
    state.timer = setInterval(tick, 1000);
  }

  function renderHero(data) {
    var html = '';
    if (data.is_live_now && data.live_match) {
      var lm = data.live_match;
      var evHtml = (lm.events && lm.events.length) ? '<div class="mc-live-ev-grid">' + lm.events.map(function (ev) {
        return '<div class="mc-live-ev"><span>' + esc(ev.icon) + ' ' + esc(ev.player) + '</span><b>' + esc(ev.time) + '\'</b></div>';
      }).join('') + '</div>' : '';
      html += '<div class="mc-live-spotlight"><div class="mc-meta-top"><span>' + esc(lm.league) + ' · ' + esc(lm.venue) + '</span><span>' + esc(lm.status_ar) + (lm.elapsed ? ' (' + esc(lm.elapsed) + ')' : '') + '</span></div>' + renderMatchup(lm, true) + evHtml + '</div>';
    }
    var cards = [];
    if (data.next_match) {
      var nm = data.next_match;
      cards.push('<div class="mc-spotlight"><div class="mc-meta-top"><span>المباراة القادمة · ' + esc(nm.league) + '</span><span>' + esc(nm.date_ar) + '</span></div>' + renderMatchup(nm, false) + (nm.time_tbd ? '' : '<div class="mc-countdown" id="mc-countdown"></div>') + renderPoll(nm) + '<div class="mc-card-foot"><span>' + esc(nm.venue) + '</span><span>' + esc(nm.time_ar) + '</span></div></div>');
    }
    if (data.latest_finished) {
      var fm = data.latest_finished;
      var chips = (fm.events && fm.events.length) ? '<div class="mc-chips">' + fm.events.slice(0, 6).map(function (ev) { return '<span class="mc-chip">' + esc(ev.icon) + ' ' + esc(ev.player) + ' (' + esc(ev.time) + '\')</span>'; }).join('') + '</div>' : '';
      cards.push('<div class="mc-spotlight is-result"><div class="mc-meta-top"><span>آخر نتيجة · ' + esc(fm.league) + '</span>' + resultBadge(fm) + '</div>' + renderMatchup(fm, true) + chips + '<div class="mc-card-foot"><span>' + esc(fm.date_ar) + '</span><button type="button" class="mc-btn-ev" data-events-id="' + esc(fm.id) + '" data-events-title="' + esc(fm.home_name + ' × ' + fm.away_name) + '">التفاصيل والإحصائيات</button></div></div>');
    }
    if (cards.length) html += '<div class="mc-hero-grid">' + cards.join('') + '</div>';
    heroBox.innerHTML = html;
    if (data.next_match && !data.next_match.time_tbd) startCountdown(data.next_match.timestamp);
  }

  function renderGrid() {
    if (!state.data) return;
    var list = state.data[state.tab === 'month' ? 'month_matches' : state.tab] || [];
    if (!list.length) {
      var msg = state.tab === 'month' ? 'لا توجد مباريات مجدولة خلال الشهر الحالي.' : (state.tab === 'upcoming' ? 'لا توجد مباريات قادمة معلنة حتى الآن.' : 'لا توجد نتائج سابقة مسجلة حالياً.');
      gridBox.innerHTML = '<div class="mc-empty-note">' + esc(msg) + '</div>';
      return;
    }
    gridBox.innerHTML = list.map(function (m) {
      var isFin = m.bucket === 'finished' || m.bucket === 'live';
      return '<article class="mc-card"><div class="mc-meta-top"><span>' + esc(m.league) + '</span>' + (resultBadge(m) || '<span>' + esc(m.status_ar) + '</span>') + '</div>' + renderMatchup(m, isFin) + '<div class="mc-card-foot"><span>' + esc(m.date_ar) + ' · ' + esc(m.venue) + '</span>' + (isFin ? '<button type="button" class="mc-btn-ev" data-events-id="' + esc(m.id) + '" data-events-title="' + esc(m.home_name + ' × ' + m.away_name) + '">التفاصيل</button>' : '<span>' + esc(m.time_ar) + '</span>') + '</div></article>';
    }).join('');
  }

  function renderModalTab() {
    var d = state.modalData;
    if (!d) return;
    if (state.mtab === 'events') {
      var evs = d.events || [];
      modalBody.innerHTML = evs.length ? evs.map(function (ev) {
        return '<div class="mc-modal-ev"><span class="mc-modal-time">' + esc(ev.time) + '\'</span><span class="mc-modal-ic">' + esc(ev.icon) + '</span><div class="mc-modal-info"><b>' + esc(ev.player) + '</b><small>' + esc(ev.label) + (ev.team ? ' · ' + esc(ev.team) : '') + (ev.assist ? ' (صناعة: ' + esc(ev.assist) + ')' : '') + '</small></div></div>';
      }).join('') : '<div class="mc-empty-note">لم تتوفر أحداث مسجلة لهذه المباراة.</div>';
    } else if (state.mtab === 'lineups') {
      var lu = d.lineups || { home: [], away: [] };
      if ((!lu.home || !lu.home.length) && (!lu.away || !lu.away.length)) {
        modalBody.innerHTML = '<div class="mc-empty-note">لم تتوفر التشكيلة لهذه المباراة.</div>';
        return;
      }
      var col = function (title, arr) {
        return '<div class="mc-lineup-col"><h4>' + esc(title) + '</h4>' + (arr || []).map(function (p) {
          return '<div class="mc-pl-row"><span class="mc-pl-num">' + esc(p.number || '—') + '</span><span>' + esc(p.name) + '</span></div>';
        }).join('') + '</div>';
      };
      var parts = (state.modalMatch || '').split(' × ');
      modalBody.innerHTML = '<div class="mc-lineup-wrap">' + col(parts[0] || 'المستضيف', lu.home) + col(parts[1] || 'الضيف', lu.away) + '</div>';
    } else {
      var sts = d.statistics || [];
      if (!sts.length) { modalBody.innerHTML = '<div class="mc-empty-note">لم تتوفر إحصائيات لهذه المباراة.</div>'; return; }
      modalBody.innerHTML = sts.map(function (s) {
        var h = parseFloat(String(s.home).replace('%', '')) || 0, a = parseFloat(String(s.away).replace('%', '')) || 0, tot = h + a;
        var hp = tot ? Math.round((h / tot) * 100) : 50;
        return '<div class="mc-stat-row"><div class="mc-stat-nums"><b>' + esc(s.home) + '</b><span>' + esc(s.label) + '</span><b>' + esc(s.away) + '</b></div><div class="mc-stat-bar"><i style="width:' + hp + '%"></i><i style="width:' + (100 - hp) + '%"></i></div></div>';
      }).join('');
    }
  }

  function openEventsModal(evId, title) {
    if (!modal) return;
    state.modalMatch = title || '';
    state.mtab = 'events';
    if (modalTabs) modalTabs.querySelectorAll('.mc-mtab').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-mtab') === 'events'); });
    modalTitle.textContent = title || 'تفاصيل المباراة';
    modalBody.innerHTML = '<div class="mc-empty-note">جاري تحميل التفاصيل...</div>';
    if (typeof modal.showModal === 'function') modal.showModal(); else modal.setAttribute('open', 'open');

    var sep = apiUrl.indexOf('?') === -1 ? '?' : '&';
    fetch(apiUrl + sep + 'events_for=' + encodeURIComponent(evId))
      .then(function (r) { return r.json(); })
      .then(function (res) { state.modalData = res; renderModalTab(); })
      .catch(function () { modalBody.innerHTML = '<div class="mc-empty-note">تعذّر تحميل التفاصيل حالياً.</div>'; });
  }

  if (modalTabs) {
    modalTabs.addEventListener('click', function (e) {
      var b = e.target.closest('.mc-mtab');
      if (!b) return;
      state.mtab = b.getAttribute('data-mtab') || 'events';
      modalTabs.querySelectorAll('.mc-mtab').forEach(function (x) { x.classList.toggle('is-active', x === b); });
      renderModalTab();
    });
  }

  if (tabsWrap) {
    tabsWrap.addEventListener('click', function (e) {
      var btn = e.target.closest('.mc-tab');
      if (!btn) return;
      state.tab = btn.getAttribute('data-tab') || 'month';
      tabsWrap.querySelectorAll('.mc-tab').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
      renderGrid();
    });
  }

  root.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-events-id]');
    if (btn) { openEventsModal(btn.getAttribute('data-events-id'), btn.getAttribute('data-events-title')); return; }

    var vbtn = e.target.closest('[data-vote-mid]');
    if (vbtn && !vbtn.disabled) {
      var fd = new FormData();
      fd.append('action', 'vote');
      fd.append('match_id', vbtn.getAttribute('data-vote-mid'));
      fd.append('pick', vbtn.getAttribute('data-vote-pick'));
      if (csrf) fd.append('_csrf', csrf);
      fetch(apiUrl, { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res && res.ok && state.data && state.data.next_match) {
            state.data.next_match.votes = res.votes;
            var box = document.getElementById('mc-poll-box');
            if (box) box.outerHTML = renderPoll(state.data.next_match);
          }
        });
    }
  });

  if (modalClose && modal) {
    modalClose.addEventListener('click', function () { if (typeof modal.close === 'function') modal.close(); else modal.removeAttribute('open'); });
    modal.addEventListener('click', function (e) { if (e.target === modal && typeof modal.close === 'function') modal.close(); });
  }

  function loadStandings() {
    if (!stWidget || !stBox) return;
    var sep = apiUrl.indexOf('?') === -1 ? '?' : '&';
    fetch(apiUrl + sep + 'standings=1')
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.ok || !res.rows || !res.rows.length) return;
        stWidget.hidden = false;
        stBox.innerHTML = '<table class="st-table"><thead><tr><th>#</th><th>الفريق</th><th>لعب</th><th>نقاط</th></tr></thead><tbody>' +
          res.rows.slice(0, 10).map(function (r) {
            return '<tr class="' + (r.is_ahli ? 'is-ahli-row' : '') + '"><td>' + esc(r.rank) + '</td><td>' + esc(r.team) + '</td><td>' + esc(r.played) + '</td><td><b>' + esc(r.points) + '</b></td></tr>';
          }).join('') + '</tbody></table>';
      }).catch(function () {});
  }

  function loadMatches() {
    fetch(apiUrl, { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (!data || !data.ok) throw new Error((data && data.message) || 'خطأ في البيانات');
        state.data = data;
        if (liveBadge) liveBadge.hidden = !data.is_live_now;
        if (syncLabel) syncLabel.textContent = 'آخر تحديث: ' + (data.synced_at || '') + (data.stale ? ' (نسخة محفوظة)' : '');
        if (state.tab === 'month' && (!data.month_matches || !data.month_matches.length)) {
          state.tab = (data.upcoming && data.upcoming.length) ? 'upcoming' : 'finished';
          if (tabsWrap) tabsWrap.querySelectorAll('.mc-tab').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-tab') === state.tab); });
        }
        renderHero(data);
        renderGrid();
        if (data.is_live_now && !state.poll) state.poll = setInterval(loadMatches, 120000);
      })
      .catch(function (err) {
        if (syncLabel) syncLabel.textContent = 'تعذّرت المزامنة المباشرة حالياً';
        gridBox.innerHTML = '<div class="mc-empty-note">تعذّر جلب جدول المباريات مؤقتاً (' + esc(err.message) + ').</div>';
      });
  }

  loadMatches();
  loadStandings();
})();