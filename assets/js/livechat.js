/* ============================================================
   aura•sites — онлайн-чат на сайте (виджет)
   Гость пишет без регистрации, отвечает ИИ, заявка уходит
   в админку и в Telegram. Никаких зависимостей.
   ============================================================ */
(function () {
  'use strict';

  var CFG = window.__LC__ || {};
  var root = document.getElementById('auraLc');
  if (!root) return;

  var $ = function (id) { return document.getElementById(id); };
  var fab = $('lcFab'), panel = $('lcPanel'), closeBtn = $('lcClose');
  var body = $('lcBody'), msgs = $('lcMsgs'), typing = $('lcTyping');
  var form = $('lcForm'), input = $('lcInput'), sendBtn = $('lcSend');
  var chips = $('lcChips'), tip = $('lcTip'), tipX = $('lcTipX'), badge = $('lcBadge');
  var chipsWrap = $('lcChipsWrap'), chipsPrev = $('lcChipsPrev'), chipsNext = $('lcChipsNext');
  var lead = $('lcLead'), leadName = $('lcLeadName'), leadContact = $('lcLeadContact');
  var leadNote = $('lcLeadNote'), leadSend = $('lcLeadSend'), leadBack = $('lcLeadBack'), leadErr = $('lcLeadErr');

  var state = {
    token: '', key: '', lastId: 0, open: false, leads: false,
    busy: false, typing: false, sending: false, unread: 0, inited: false, fast: null
  };

  var LS_T = 'aura_lc_t', LS_K = 'aura_lc_k', LS_TIP = 'aura_lc_tip';

  /* ---------------- сеть ---------------- */

  function qs(action, data, isPost) {
    var p = new URLSearchParams();
    p.set('a', action);
    if (state.token) p.set('t', state.token);
    if (state.key) p.set('k', state.key);
    if (data) Object.keys(data).forEach(function (k) { p.set(k, data[k]); });
    if (!isPost) p.set('_', String(Date.now())); // защита от кэша прокси/CDN

    var opt = { credentials: 'same-origin', headers: {} };
    var url = CFG.api || '/livechat-api.php';
    if (isPost) {
      opt.method = 'POST';
      opt.headers['Content-Type'] = 'application/x-www-form-urlencoded;charset=UTF-8';
      opt.body = p.toString();
    } else {
      url += '?' + p.toString();
    }
    return fetch(url, opt).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: 'Сервер не ответил. Попробуйте ещё раз.' }; });
    }).catch(function () {
      return { ok: false, error: 'Нет связи с сервером. Проверьте интернет.' };
    });
  }

  /* ---------------- разметка ---------------- */

  function scrollDown(force) {
    if (!body) return;
    if (force || body.scrollHeight - body.scrollTop - body.clientHeight < 220) {
      body.scrollTop = body.scrollHeight;
    }
  }

  function appendHtml(html) {
    if (!html) return 0;
    var tmp = document.createElement('div');
    tmp.innerHTML = html;
    localizeTimes(tmp);
    var nodes = tmp.querySelectorAll('[data-id]');
    var frag = document.createDocumentFragment();
    var added = 0;
    var hasMe = false;

    if (!nodes.length) {
      msgs.insertAdjacentHTML('beforeend', html);
      scrollDown(false);
      return 1;
    }

    Array.prototype.forEach.call(nodes, function (el) {
      var id = parseInt(el.getAttribute('data-id'), 10) || 0;
      if (id && id <= state.lastId) return;
      if (id && msgs.querySelector('[data-id="' + id + '"]')) return;
      if (el.classList.contains('lc-msg--me')) hasMe = true;
      frag.appendChild(el);
      if (id > state.lastId) state.lastId = id;
      added++;
    });

    if (added) {
      msgs.appendChild(frag);
      /* Наше сообщение пришло с сервера — убираем «временный» пузырь. */
      if (hasMe) {
        var pd = msgs.querySelector('.lc-pending');
        if (pd && pd.parentNode) pd.parentNode.removeChild(pd);
      }
      scrollDown(false);
    }
    return added;
  }

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /* ---------------- время клиента (а не сервера/Москвы) ---------------- */

  /** Unix-время → «ЧЧ:ММ» (или «ДД.ММ ЧЧ:ММ») в часовом поясе браузера. */
  function localTime(ts) {
    var d = new Date(ts * 1000);
    if (isNaN(d.getTime())) return '';
    var hh = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
    var now = new Date();
    if (d.getFullYear() === now.getFullYear() && d.getMonth() === now.getMonth() && d.getDate() === now.getDate()) {
      return hh;
    }
    return ('0' + d.getDate()).slice(-2) + '.' + ('0' + (d.getMonth() + 1)).slice(-2) + ' ' + hh;
  }

  /** Переписать все <time data-ts="…"> внутри scope в местное время клиента. */
  function localizeTimes(scope) {
    var list = (scope || document).querySelectorAll('time[data-ts]');
    Array.prototype.forEach.call(list, function (el) {
      var ts = parseInt(el.getAttribute('data-ts'), 10);
      var t = ts ? localTime(ts) : '';
      if (t) el.textContent = t;
    });
  }

  function addMe(text) {
    var t = new Date();
    var hh = ('0' + t.getHours()).slice(-2) + ':' + ('0' + t.getMinutes()).slice(-2);
    var el = document.createElement('div');
    el.className = 'lc-msg lc-msg--me lc-pending';
    el.innerHTML = '<div class="lc-bub">' + esc(text) + '<time>' + hh + '</time></div>';
    msgs.appendChild(el);
    scrollDown(true);
    return el;
  }

  function addBot(text, time) {
    msgs.insertAdjacentHTML('beforeend',
      '<div class="lc-msg lc-msg--bot"><span class="lc-ava" aria-hidden="true">✦</span>' +
      '<div class="lc-bub"><b>Аура — ИИ-помощник</b>' + esc(text).replace(/\n/g, '<br>') +
      (time ? '<time>' + esc(time) + '</time>' : '') + '</div></div>');
    scrollDown(true);
  }

  function addSys(text) {
    msgs.insertAdjacentHTML('beforeend', '<div class="lc-sys">' + esc(text) + '</div>');
    scrollDown(true);
  }

  function setTyping(on) {
    state.typing = !!on;
    typing.hidden = !on;
    if (on) scrollDown(true);
  }

  function bump(n) {
    state.unread += n;
    if (state.unread > 0 && !state.open) {
      badge.hidden = false;
      badge.textContent = state.unread > 9 ? '9+' : String(state.unread);
    }
  }

  /* ---------------- быстрые кнопки ---------------- */

  var suppressChipClick = false;

  function renderChips() {
    var list = (CFG.chips || []);
    var html = '';
    list.forEach(function (t) {
      html += '<button type="button" class="lc-chip" data-say="' + esc(t) + '">' + esc(t) + '</button>';
    });
    html += '<button type="button" class="lc-chip lc-chip--lead" data-lead="1">Оставить заявку</button>';
    if (CFG.tg) html += '<a class="lc-chip" href="' + esc(CFG.tg) + '" target="_blank" rel="noopener">Telegram мастера</a>';
    if (CFG.vk) html += '<a class="lc-chip" href="' + esc(CFG.vk) + '" target="_blank" rel="noopener">ВКонтакте</a>';
    chips.innerHTML = html;
    chips.scrollLeft = 0;
    updateChipsArrows();
    setTimeout(updateChipsArrows, 350);
  }

  /** Показать/спрятать стрелки и погасить их на краях ленты. */
  function updateChipsArrows() {
    if (!chips || !chipsWrap) return;
    var over = chips.scrollWidth - chips.clientWidth > 4;
    chipsWrap.classList.toggle('has-overflow', over);
    if (chipsPrev) {
      chipsPrev.hidden = !over;
      chipsPrev.disabled = chips.scrollLeft <= 2;
    }
    if (chipsNext) {
      chipsNext.hidden = !over;
      chipsNext.disabled = chips.scrollLeft >= chips.scrollWidth - chips.clientWidth - 2;
    }
  }

  function chipsStep(dir) {
    if (!chips) return;
    var step = Math.max(140, Math.round(chips.clientWidth * 0.7));
    if (chips.scrollTo) {
      chips.scrollTo({ left: chips.scrollLeft + dir * step, behavior: 'smooth' });
    } else {
      chips.scrollLeft += dir * step;
    }
  }

  (function initChipsScroller() {
    if (!chips) return;

    if (chipsPrev) chipsPrev.addEventListener('click', function () { chipsStep(-1); });
    if (chipsNext) chipsNext.addEventListener('click', function () { chipsStep(1); });
    chips.addEventListener('scroll', updateChipsArrows, { passive: true });
    window.addEventListener('resize', updateChipsArrows);

    /* свайп мышью на компьютере (на телефоне работает нативный свайп) */
    var drag = null;
    function endDrag() {
      if (!drag) return;
      if (drag.moved) {
        suppressChipClick = true;
        setTimeout(function () { suppressChipClick = false; }, 80);
      }
      drag = null;
      chips.classList.remove('is-drag');
      updateChipsArrows();
    }
    chips.addEventListener('pointerdown', function (e) {
      if (e.pointerType === 'touch') return;
      if (e.pointerType === 'mouse' && e.button !== 0) return;
      drag = { x: e.clientX, left: chips.scrollLeft, moved: false };
      chips.classList.add('is-drag');
    });
    window.addEventListener('pointermove', function (e) {
      if (!drag) return;
      var dx = e.clientX - drag.x;
      if (!drag.moved && Math.abs(dx) > 5) drag.moved = true;
      if (drag.moved) {
        chips.scrollLeft = drag.left - dx;
        if (e.cancelable) e.preventDefault();
      }
    });
    window.addEventListener('pointerup', endDrag);
    window.addEventListener('pointercancel', endDrag);
    chips.addEventListener('dragstart', function (e) { e.preventDefault(); });

    /* колесо мыши / трекпад: вертикальный скролл → горизонтальный */
    chips.addEventListener('wheel', function (e) {
      if (chips.scrollWidth - chips.clientWidth <= 4) return;
      var d = Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : e.deltaY;
      if (!d) return;
      e.preventDefault();
      chips.scrollLeft += d;
      updateChipsArrows();
    }, { passive: false });

    /* стрелки на клавиатуре, когда фокус на ленте или на кнопке */
    chips.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight') { e.preventDefault(); chipsStep(1); }
      else if (e.key === 'ArrowLeft') { e.preventDefault(); chipsStep(-1); }
    });
  })();

  /* ---------------- инициализация ---------------- */

  function init() {
    if (state.inited) return Promise.resolve();
    state.inited = true;

    try {
      state.token = localStorage.getItem(LS_T) || '';
      state.key = localStorage.getItem(LS_K) || '';
    } catch (e) { /* приватный режим */ }

    return qs('init', null, false).then(function (r) {
      if (!r || !r.ok) {
        state.inited = false;
        return;
      }
      if (r.token) {
        state.token = r.token;
        state.key = r.key || '';
        try {
          localStorage.setItem(LS_T, state.token);
          localStorage.setItem(LS_K, state.key);
        } catch (e) {}
      }
      if (r.history) {
        msgs.innerHTML = r.history;
        localizeTimes(msgs);
        state.lastId = r.last_id || 0;
        scrollDown(true);
      } else if (r.greet) {
        addBot(r.greet);
      }
      if (r.chips && r.chips.length) { CFG.chips = r.chips; renderChips(); }
      if (r.typing) { setTyping(true); fastPoll(); }
    });
  }

  /* ---------------- опрос ---------------- */

  function poll() {
    if (state.busy || !state.token) return;
    state.busy = true;
    qs('poll', { since: state.lastId }, false).then(function (r) {
      state.busy = false;
      if (!r || !r.ok) return;
      var added = appendHtml(r.html);
      if (r.last_id && r.last_id > state.lastId) state.lastId = r.last_id;
      if (added && !state.open) bump(1);
      /* если в этой пачке уже пришёл ответ ИИ/мастера — «печатает» не показываем */
      var answered = !!(added && r.html && (r.html.indexOf('lc-msg--bot') >= 0 || r.html.indexOf('lc-sys') >= 0));
      var typing = !!r.typing && !answered;
      setTyping(typing);
      if (typing) fastPoll();
    });
  }

  function fastPoll() {
    if (state.fast) return;
    state.fast = setInterval(function () {
      if (!state.token) return;
      poll();
      if (!state.typing) { clearInterval(state.fast); state.fast = null; }
    }, 1800);
    // страховка: не крутить вечно
    setTimeout(function () {
      if (state.fast) { clearInterval(state.fast); state.fast = null; }
    }, 60000);
  }

  /* ---------------- открыть / закрыть ---------------- */

  function hideTip() {
    if (!tip) return;
    tip.classList.remove('is-in');
    tip.hidden = true;
    try { localStorage.setItem(LS_TIP, '1'); } catch (e) {}
  }

  function openChat() {
    state.open = true;
    root.setAttribute('data-open', '1');
    panel.hidden = false;
    fab.setAttribute('aria-expanded', 'true');
    fab.setAttribute('aria-label', 'Свернуть онлайн-чат');
    state.unread = 0;
    badge.hidden = true;
    hideTip();
    init().then(function () { scrollDown(true); poll(); });
    setTimeout(updateChipsArrows, 80);
    setTimeout(function () { if (input && !state.leads) input.focus(); }, 240);
  }

  function closeChat() {
    state.open = false;
    root.setAttribute('data-open', '0');
    panel.hidden = true;
    fab.setAttribute('aria-expanded', 'false');
    fab.setAttribute('aria-label', 'Открыть онлайн-чат');
  }

  fab.addEventListener('click', function () { state.open ? closeChat() : openChat(); });
  closeBtn.addEventListener('click', closeChat);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && state.open) closeChat();
  });
  if (tipX) tipX.addEventListener('click', function (e) { e.stopPropagation(); hideTip(); });
  if (tip) tip.addEventListener('click', openChat);

  /* ---------------- отправка ---------------- */

  function sendText(text) {
    text = (text || '').trim();
    if (!text || state.sending) return;
    if (text.length > 2000) text = text.slice(0, 2000);

    state.sending = true;
    sendBtn.disabled = true;
    input.value = '';
    autoGrow();

    /* Показываем сообщение и «Аура печатает…» сразу, не дожидаясь сервера. */
    var pending = addMe(text);
    if (CFG.ai !== false) { setTyping(true); }

    qs('send', { body: text, page: location.href }, true).then(function (r) {
      state.sending = false;
      sendBtn.disabled = false;

      if (!r || !r.ok) {
        removePending(pending);
        setTyping(false);
        addSys((r && r.error) ? r.error : 'Не удалось отправить сообщение.');
        return;
      }

      appendHtml(r.html || '');
      removePending(pending);
      if (r.id && r.id > state.lastId) state.lastId = r.id;
      if (r.ai) { setTyping(true); fastPoll(); } else { setTyping(false); }
    });
  }

  function removePending(el) {
    if (el && el.parentNode) { el.parentNode.removeChild(el); }
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    sendText(input.value);
  });

  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      sendText(input.value);
    }
  });

  function autoGrow() {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 110) + 'px';
  }
  input.addEventListener('input', autoGrow);

  chips.addEventListener('click', function (e) {
    if (suppressChipClick) { suppressChipClick = false; return; }
    var c = e.target.closest('.lc-chip');
    if (!c) return;
    if (c.getAttribute('data-lead')) { openLead(); return; }
    var say = c.getAttribute('data-say');
    if (say) sendText(say);
  });

  /* ---------------- заявка ---------------- */

  function openLead() {
    state.leads = true;
    lead.hidden = false;
    body.hidden = true;
    if (chipsWrap) { chipsWrap.hidden = true; } else { chips.hidden = true; }
    form.hidden = true;
    leadErr.hidden = true;
    setTyping(false);
    setTimeout(function () { leadName.focus(); }, 120);
  }

  function closeLead() {
    state.leads = false;
    lead.hidden = true;
    body.hidden = false;
    if (chipsWrap) { chipsWrap.hidden = false; } else { chips.hidden = false; }
    form.hidden = false;
    if (typeof updateChipsArrows === 'function') updateChipsArrows();
    setTimeout(function () { input.focus(); }, 120);
  }

  leadBack.addEventListener('click', closeLead);

  leadSend.addEventListener('click', function () {
    var name = (leadName.value || '').trim();
    var contact = (leadContact.value || '').trim();
    var note = (leadNote.value || '').trim();

    if (name.length < 2) { showLeadErr('Напишите, как к вам обращаться.'); leadName.focus(); return; }
    if (contact.length < 3) { showLeadErr('Оставьте телефон, @telegram или ссылку ВК.'); leadContact.focus(); return; }

    leadSend.disabled = true;
    leadErr.hidden = true;

    var chain = state.token ? Promise.resolve() : init();
    chain.then(function () {
      return qs('lead', { name: name, contact: contact, note: note, page: location.href }, true);
    }).then(function (r) {
      leadSend.disabled = false;
      if (!r || !r.ok) { showLeadErr((r && r.error) ? r.error : 'Не получилось отправить заявку.'); return; }
      closeLead();
      if (r.html) {
        msgs.insertAdjacentHTML('beforeend', r.html);
        localizeTimes(msgs);
        scrollDown(true);
      }
      if (r.last_id && r.last_id > state.lastId) state.lastId = r.last_id;
      input.value = '';
      try { localStorage.setItem(LS_TIP, '1'); } catch (e) {}
    });
  });

  function showLeadErr(t) {
    leadErr.textContent = t;
    leadErr.hidden = false;
  }

  /* ---------------- подсказка при входе ---------------- */

  function showTip() {
    if (!tip || state.open) return;
    var seen = '';
    try { seen = localStorage.getItem(LS_TIP) || ''; } catch (e) {}
    if (seen === '1') return;
    if (window.innerWidth < 700) return;
    tip.hidden = false;
    requestAnimationFrame(function () { tip.classList.add('is-in'); });
  }

  /* ---------------- полёт звезды с логотипа ---------------- */

  function catmullRom(points) {
    var d = 'M ' + points[0].x.toFixed(1) + ' ' + points[0].y.toFixed(1);
    for (var i = 0; i < points.length - 1; i++) {
      var p0 = points[i - 1] || points[i];
      var p1 = points[i];
      var p2 = points[i + 1];
      var p3 = points[i + 2] || p2;
      var c1x = p1.x + (p2.x - p0.x) / 6;
      var c1y = p1.y + (p2.y - p0.y) / 6;
      var c2x = p2.x - (p3.x - p1.x) / 6;
      var c2y = p2.y - (p3.y - p1.y) / 6;
      d += ' C ' + c1x.toFixed(1) + ' ' + c1y.toFixed(1) + ', ' + c2x.toFixed(1) + ' ' + c2y.toFixed(1) + ', ' + p2.x.toFixed(1) + ' ' + p2.y.toFixed(1);
    }
    return d;
  }

  function flyIn() {
    var fly = document.getElementById('lcFly');
    var fab = document.getElementById('lcFab');
    if (!fly || !fab) return;

    window.__lcFabHidden = 0;

    var reduce = false;
    try { reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) {}
    var supportsOffset = !!(window.CSS && CSS.supports && CSS.supports('offset-path', "path('M0 0 L1 1')"));

    if (reduce || !supportsOffset || !fly.animate) {
      if (fly.parentNode) fly.parentNode.removeChild(fly);
      fab.classList.remove('is-hidden');
      return;
    }

    var logo = document.querySelector('.logo');
    var sr = logo ? logo.getBoundingClientRect() : { left: 36, top: 36, width: 26, height: 26 };
    var fr = fab.getBoundingClientRect();
    var sx = sr.left + sr.width / 2;
    var sy = sr.top + sr.height / 2;
    var ex = fr.left + fr.width / 2;
    var ey = fr.top + fr.height / 2;
    var dx = ex - sx;
    var dy = ey - sy;
    var H = window.innerHeight;

    var pts = [
      { x: sx, y: sy },
      { x: sx + dx * 0.24, y: sy + dy * 0.18 + H * 0.10 },
      { x: sx + dx * 0.46, y: sy + dy * 0.36 - H * 0.12 },
      { x: sx + dx * 0.68, y: sy + dy * 0.56 + H * 0.10 },
      { x: sx + dx * 0.86, y: sy + dy * 0.76 - H * 0.08 },
      { x: ex, y: ey }
    ];

    if (logo) {
      logo.classList.remove('lc-shake');
      void logo.offsetWidth;
      logo.classList.add('lc-shake');
    }

    fly.style.offsetPath = "path('" + catmullRom(pts) + "')";
    fly.style.offsetAnchor = '50% 50%';
    fly.style.opacity = '1';

    var anim = fly.animate([
      { offsetDistance: '0%', opacity: 0, transform: 'scale(.35)' },
      { offsetDistance: '8%', opacity: 1, transform: 'scale(1.2)', easing: 'cubic-bezier(.3,0,.2,1)' },
      { offsetDistance: '30%', transform: 'scale(.9)', easing: 'cubic-bezier(.45,0,.55,1)' },
      { offsetDistance: '55%', transform: 'scale(1.25)', easing: 'cubic-bezier(.45,0,.55,1)' },
      { offsetDistance: '78%', transform: 'scale(.95)', easing: 'cubic-bezier(.45,0,.55,1)' },
      { offsetDistance: '92%', transform: 'scale(1.12)', easing: 'cubic-bezier(.45,0,.55,1)' },
      { offsetDistance: '100%', opacity: 0, transform: 'scale(.25)' }
    ], { duration: 2100, delay: 1150, easing: 'linear', fill: 'both' });

    var done = false;
    function finish() {
      if (done) return;
      done = true;
      if (fly.parentNode) fly.parentNode.removeChild(fly);
      fab.classList.remove('is-hidden');
      fab.classList.add('is-ready');
    }
    anim.onfinish = finish;
    setTimeout(finish, 3600);
  }

  /* ---------------- старт ---------------- */

  renderChips();
  init().then(function () {
    state.lastId = state.lastId || 0;
  });
  flyIn();

  setInterval(function () {
    if (state.open) poll();
  }, CFG.ping || 4000);

  setInterval(function () {
    if (!state.open && state.token) poll();
  }, CFG.idle || 45000);

  setTimeout(showTip, 5200);

  document.addEventListener('visibilitychange', function () {
    if (!document.hidden && state.open) poll();
  });
})();
