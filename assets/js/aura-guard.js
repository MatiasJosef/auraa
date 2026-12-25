/* aura-guard v1 — защита демо-сайтов aura•sites.
   Этот скрипт встраивается в защищённую страницу автоматически (lib/guard.php).
   Он проверяет лицензионный ключ (#aura-guard): подпись ECDSA P-256, домен,
   папку и срок, затем расшифровывает страницу (#aura-vault, AES-256-GCM).
   При любой ошибке — заглушка «Сайт заблокирован» остаётся на экране. */
(function () {
  'use strict';

  var D = document, W = window, de = D.documentElement;
  var state = 0, CODE = '', STOP = {}, BOOT = 'aura-boot';

  function el(id) { return D.getElementById(id); }
  function txt(id) { var n = el(id); return n ? (n.textContent || '') : ''; }
  function now() { return Math.floor(Date.now() / 1000); }

  if ((' ' + de.className + ' ').indexOf(' ' + BOOT + ' ') < 0) {
    de.className = (de.className ? de.className + ' ' : '') + BOOT;
  }

  function putCode() {
    var n = el('aura-lock-code');
    if (n) n.textContent = CODE || '—';
  }

  function show(code) {
    if (state === 2) return;
    state = 2;
    if (!CODE) CODE = code || 'E0';
    de.className = (' ' + de.className + ' ').replace(' ' + BOOT + ' ', ' ').replace(/^\s+|\s+$/g, '');
    if (D.readyState === 'loading') {
      D.addEventListener('DOMContentLoaded', putCode);
    } else {
      putCode();
    }
  }

  function block(code) { show(code); throw STOP; }

  function b64u(s) {
    s = String(s).replace(/-/g, '+').replace(/_/g, '/');
    while (s.length % 4) s += '=';
    var bin = atob(s), n = bin.length, out = new Uint8Array(n), i;
    for (i = 0; i < n; i++) out[i] = bin.charCodeAt(i);
    return out;
  }

  function strb(s) {
    if (W.TextEncoder) return new TextEncoder().encode(s);
    var u = unescape(encodeURIComponent(s)), out = new Uint8Array(u.length), i;
    for (i = 0; i < u.length; i++) out[i] = u.charCodeAt(i);
    return out;
  }

  function unb(b) {
    if (W.TextDecoder) return new TextDecoder('utf-8').decode(b);
    var n = b.length, a = new Array(n), i;
    for (i = 0; i < n; i++) a[i] = String.fromCharCode(b[i]);
    try { return decodeURIComponent(escape(a.join(''))); } catch (e) { return a.join(''); }
  }

  function hex(b, n) {
    var u = new Uint8Array(b), s = '', i;
    for (i = 0; i < n && i < u.length; i++) s += (u[i] < 16 ? '0' : '') + u[i].toString(16);
    return s;
  }

  function hostOk(p, h) {
    p = String(p || '').toLowerCase();
    h = String(h || '').toLowerCase();
    if (p.slice(0, 4) === 'www.') p = p.slice(4);
    if (h.slice(0, 4) === 'www.') h = h.slice(4);
    if (!p) return false;
    if (p.slice(0, 2) === '*.') {
      var base = p.slice(1);
      return h.length > base.length && h.slice(-base.length) === base;
    }
    return h === p;
  }

  function folderOk(f, path) {
    if (!f || f === '*') return true;
    f = String(f).toLowerCase();
    path = String(path || '').toLowerCase();
    return path.indexOf('/' + f + '/') >= 0 || path.slice(-(f.length + 1)) === '/' + f;
  }

  function folderNow() {
    var m = String(location.pathname || '').match(/\/([^\/]+)\/?$/);
    return m ? m[1].toLowerCase() : '';
  }

  function cacheGet(k) {
    try { return JSON.parse(W.sessionStorage.getItem(k) || 'null'); } catch (e) { return null; }
  }
  function cachePut(k, v) {
    try { W.sessionStorage.setItem(k, JSON.stringify(v)); } catch (e) {}
  }

  /* Сверка с сервером после расшифровки: отозванный или удалённый
     в админке ключ блокирует сайт. Ответ кэшируется на 10 минут. */
  function online(cfg, payload, sig, token) {
    if (!cfg.api || !W.fetch) return;
    var ck = 'aura-gk:' + (payload.id || '');
    var c = cacheGet(ck);
    if (c && c.ok === true && now() - c.ts < 600) return;

    W.crypto.subtle.digest('SHA-256', strb(sig)).then(function (b) {
      var url = cfg.api + (cfg.api.indexOf('?') < 0 ? '?' : '&')
        + 'k=' + encodeURIComponent(payload.id || '')
        + '&d=' + encodeURIComponent(location.hostname)
        + '&f=' + encodeURIComponent(folderNow())
        + '&h=' + hex(b, 8)
        + '&t=' + Math.floor(Date.now() / 1000);
      return W.fetch(url, { credentials: 'omit', cache: 'no-store' });
    }).then(function (r) {
      return r.json();
    }).then(function (r) {
      if (r && r.ok === true) {
        cachePut(ck, { ok: true, ts: now() });
      } else if (r && r.ok === false) {
        cachePut(ck, { ok: false, ts: now() });
        try { location.reload(); } catch (e) { try { location.href = location.href; } catch (e2) {} }
      }
      /* Сервер недоступен или ответ непонятный — не блокируем:
         локальная проверка подписи и домена уже пройдена. */
    })['catch'](function () {});
  }

  function boot() {
    var G = txt('aura-guard'), V = txt('aura-vault');
    if (!G || !V) return block('K0');          // ключ или хранилище удалены из кода

    var cfg;
    try { cfg = JSON.parse(G); } catch (e) { return block('K0'); }
    if (!cfg || !cfg.t || !cfg.pk) return block('K0');

    var token = String(cfg.t);
    var parts = token.split('.');
    if (parts.length !== 2 || !parts[0] || !parts[1]) return block('K1');

    var payload;
    try { payload = JSON.parse(unb(b64u(parts[0]))); } catch (e) { return block('K1'); }
    if (!payload || typeof payload !== 'object') return block('K1');

    if (!hostOk(payload.d, location.hostname)) return block('D1');   // ключ выдан для другого домена
    if (!folderOk(payload.f, location.pathname)) return block('F1'); // ключ выдан для другой папки
    if (payload.x && now() > payload.x) return block('E1');          // срок ключа истёк

    var ck = 'aura-gk:' + (payload.id || '');
    var cached = cacheGet(ck);
    if (cached && cached.ok === false && now() - cached.ts < 600) return block('R1');

    var subtle = W.crypto && W.crypto.subtle;
    if (!subtle) return block('B1');            // нужен https и современный браузер

    var vault = V.replace(/\s+/g, '');

    subtle.importKey('raw', b64u(cfg.pk), { name: 'ECDSA', namedCurve: 'P-256' }, false, ['verify'])
      .then(function (key) {
        return subtle.verify({ name: 'ECDSA', hash: { name: 'SHA-256' } }, key, b64u(parts[1]), strb(parts[0]));
      })
      .then(function (ok) {
        if (!ok) throw block('K1');             // ключ изменён
        return subtle.digest('SHA-256', strb('aura-guard:v1|' + token));
      })
      .then(function (km) {
        return subtle.importKey('raw', km, 'AES-GCM', false, ['decrypt']);
      })
      .then(function (akey) {
        var raw = b64u(vault);
        return subtle.decrypt({ name: 'AES-GCM', iv: raw.slice(0, 12) }, akey, raw.slice(12));
      })
      .then(function (plain) {
        var html = unb(new Uint8Array(plain));
        if (!html || html.charAt(0) !== '<') throw block('C1');
        state = 1;
        D.open();
        D.write(html);
        D.close();
        online(cfg, payload, parts[1], token);
      })
      ['catch'](function (e) { if (e !== STOP) show('E0'); });
  }

  try { boot(); } catch (e) { if (e !== STOP) show('E0'); }
  setTimeout(function () { if (state === 0) show('T1'); }, 10000);
})();
