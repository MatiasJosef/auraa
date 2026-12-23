(function () {
  if (window.__auraDemoNotice) return;
  window.__auraDemoNotice = true;
  if (window.top !== window.self) return;

  var CATALOG = 'https://up.aura-assistant.ru';
  var VK_MSG = 'https://vk.me/aurasites';
  var TG_MSG = 'https://t.me/aurasites';
  var VK_GROUP = 'https://vk.com/aurasites';
  var WAIT = 5;

  function cssVar(names, fallback) {
    var cs = getComputedStyle(document.documentElement);
    for (var i = 0; i < names.length; i++) {
      var v = cs.getPropertyValue(names[i]).trim();
      if (v) return v;
    }
    return fallback;
  }
  function rgb(str) {
    var m = str.match(/rgba?\(([^)]+)\)/);
    if (m) { var p = m[1].split(',').map(parseFloat); return [p[0], p[1], p[2]]; }
    m = str.match(/^#([0-9a-f]{6})$/i);
    if (m) { var h = m[1]; return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)]; }
    return null;
  }
  function lum(c) { return c ? (0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]) / 255 : 0; }

  function init() {
    var bodyCS = getComputedStyle(document.body);
    var light = lum(rgb(bodyCS.backgroundColor)) > 0.6;
    var accent = cssVar(['--org', '--rose', '--am', '--v', '--gold', '--amber', '--red', '--c', '--bl'], '#8b5cf6');
    var tx = cssVar(['--tx', '--ink', '--cream'], light ? '#2c2620' : '#f2f2f5');
    var mut = cssVar(['--mut'], light ? '#8d7a6e' : '#9b9ba6');
    var panel = cssVar(['--panel', '--panel2', '--dark2'], light ? '#fffdf8' : '#15151d');
    var line = cssVar(['--line'], light ? 'rgba(0,0,0,.12)' : 'rgba(255,255,255,.12)');
    var font = bodyCS.fontFamily || 'sans-serif';
    var hEl = document.querySelector('h1, h2');
    var hFont = hEl ? getComputedStyle(hEl).fontFamily : font;
    var onAccent = lum(rgb(accent)) > 0.62 ? '#1c1608' : '#ffffff';

    var st = document.createElement('style');
    st.textContent =
      '.aura-dm-ov{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(5,5,10,' + (light ? '.45' : '.62') + ');backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);opacity:0;transition:opacity .35s ease}' +
      '.aura-dm-ov.on{opacity:1}' +
      '.aura-dm-card{position:relative;width:min(460px,100%);max-height:calc(100vh - 48px);overflow:auto;text-align:center;border-radius:22px;padding:38px 34px 30px;background:' + panel + ';color:' + tx + ';border:1px solid ' + line + ';border-top:3px solid ' + accent + ';box-shadow:0 30px 90px rgba(0,0,0,.55);font-family:' + font + ';transform:translateY(14px);transition:transform .35s ease}' +
      '.aura-dm-ov.on .aura-dm-card{transform:none}' +
      '.aura-dm-badge{display:inline-block;font-size:11px;font-weight:700;letter-spacing:3px;text-transform:uppercase;color:' + accent + ';border:1px solid ' + line + ';border-radius:999px;padding:8px 18px}' +
      '.aura-dm-logo{margin-top:18px;font-size:26px;font-weight:800;font-family:' + hFont + ';color:' + tx + '}' +
      '.aura-dm-logo b{color:' + accent + ';font-weight:800}' +
      '.aura-dm-card h2{margin:14px 0 0;font-size:24px;line-height:1.25;font-weight:800;font-family:' + hFont + ';color:' + tx + '}' +
      '.aura-dm-card p{margin:12px 0 0;font-size:14.5px;line-height:1.6;color:' + mut + '}' +
      '.aura-dm-btns{margin-top:22px;display:flex;flex-direction:column;gap:10px}' +
      '.aura-dm-btn{display:block;padding:13px 18px;border-radius:999px;font-size:14.5px;font-weight:700;text-decoration:none;transition:filter .2s,background .2s}' +
      '.aura-dm-btn.pri{background:' + accent + ';color:' + onAccent + '}' +
      '.aura-dm-btn.pri:hover{filter:brightness(1.1)}' +
      '.aura-dm-btn.sec{border:1px solid ' + line + ';color:' + tx + ';background:transparent}' +
      '.aura-dm-btn.sec:hover{border-color:' + accent + ';color:' + accent + '}' +
      '.aura-dm-contacts{margin-top:16px;font-size:12.5px;color:' + mut + '}' +
      '.aura-dm-contacts a{color:' + accent + ';text-decoration:none;font-weight:600}' +
      '.aura-dm-contacts a:hover{text-decoration:underline}' +
      '.aura-dm-site{margin-top:18px;padding-top:16px;border-top:1px solid ' + line + ';font-size:13px;color:' + mut + '}' +
      '.aura-dm-site a{display:inline-block;margin-top:4px;color:' + accent + ';font-weight:700;text-decoration:none;letter-spacing:.4px}' +
      '.aura-dm-site a:hover{text-decoration:underline}' +
      '.aura-dm-x{position:absolute;top:12px;right:12px;min-width:34px;height:34px;display:flex;align-items:center;justify-content:center;border-radius:50%;font-size:12px;color:' + mut + ';font-family:' + font + '}' +
      '.aura-dm-x button{all:unset;cursor:pointer;width:34px;height:34px;display:flex;align-items:center;justify-content:center;border-radius:50%;font-size:19px;line-height:1;color:' + mut + ';border:1px solid ' + line + ';transition:color .2s,border-color .2s}' +
      '.aura-dm-x button:hover{color:' + accent + ';border-color:' + accent + '}';
    document.head.appendChild(st);

    var ov = document.createElement('div');
    ov.className = 'aura-dm-ov';
    ov.setAttribute('role', 'dialog');
    ov.setAttribute('aria-modal', 'true');
    ov.innerHTML =
      '<div class="aura-dm-card">' +
      '<div class="aura-dm-x"><span class="aura-dm-wait"></span></div>' +
      '<span class="aura-dm-badge">✦ живое демо</span>' +
      '<div class="aura-dm-logo">aura<b>•</b>sites</div>' +
      '<h2>Понравился этот сайт?<br>Его можно приобрести</h2>' +
      '<p>Этот шаблон принадлежит компании aura•sites. Адаптирую тексты, фото и контакты под ваш бренд за 1–3 рабочих дня — или соберу похожий сайт с нуля под вашу идею.</p>' +
      '<div class="aura-dm-btns">' +
      '<a class="aura-dm-btn pri" href="' + VK_MSG + '" target="_blank" rel="noopener">Написать во ВКонтакте</a>' +
      '<a class="aura-dm-btn sec" href="' + TG_MSG + '" target="_blank" rel="noopener">Написать в Telegram</a>' +
      '</div>' +
      '<div class="aura-dm-contacts">ВКонтакте: <a href="' + VK_GROUP + '" target="_blank" rel="noopener">vk.com/aurasites</a> · Telegram: <a href="' + TG_MSG + '" target="_blank" rel="noopener">@aurasites</a></div>' +
      '<div class="aura-dm-site">Все готовые сайты и условия — в каталоге<br><a href="' + CATALOG + '" target="_blank" rel="noopener">up.aura-assistant.ru ↗</a></div>' +
      '</div>';
    document.body.appendChild(ov);

    var prevOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    requestAnimationFrame(function () { requestAnimationFrame(function () { ov.classList.add('on'); }); });

    var unlocked = false;
    var waitEl = ov.querySelector('.aura-dm-wait');
    var left = WAIT;
    waitEl.textContent = '✕ через ' + left + ' с';
    var timer = setInterval(function () {
      left--;
      if (left > 0) { waitEl.textContent = '✕ через ' + left + ' с'; return; }
      clearInterval(timer);
      unlocked = true;
      var x = ov.querySelector('.aura-dm-x');
      x.innerHTML = '<button type="button" aria-label="Закрыть">✕</button>';
      x.querySelector('button').addEventListener('click', close);
    }, 1000);

    function close() {
      if (!unlocked) return;
      ov.classList.remove('on');
      document.body.style.overflow = prevOverflow;
      document.removeEventListener('keydown', onKey);
      setTimeout(function () { ov.remove(); st.remove(); }, 350);
    }
    function onKey(e) { if (e.key === 'Escape') close(); }
    document.addEventListener('keydown', onKey);
    ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(init, 400); });
  else setTimeout(init, 400);
})();
