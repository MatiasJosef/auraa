/* ============================================================
   AURA ✦ — заглушка «Технические работы»
   3D-звезда из частиц, кольца, живой статус, параллакс
   ============================================================ */
(function () {
  'use strict';

  var doc = document;
  var reduced = !!(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches);

  /* ============================================================
     1. Canvas: 3D-звезда + орбиты + пыль
     ============================================================ */
  var cv = doc.getElementById('mtCanvas');
  if (cv && cv.getContext) {
    (function () {
      var ctx = cv.getContext('2d', { alpha: true });
      if (!ctx) return;

      var W = 0, H = 0, DPR = 1, CX = 0, CY = 0, R = 180;
      var small = Math.min(window.innerWidth, window.innerHeight) < 720;
      var N  = small ? 430 : 720;   // частицы звезды
      var RN = small ? 90  : 150;   // точки на кольцо
      var DN = small ? 46  : 90;    // фоновая пыль
      var FOV = 1000;
      var star = [], rings = [], dust = [];
      var gRX = 0, gRY = 0, mx = 0, my = 0, tmx = 0, tmy = 0;
      var last = performance.now(), t0 = last;
      var emblem = doc.getElementById('mtEmblem');

      function build() {
        star = []; rings = []; dust = [];
        var i, a;

        /* звезда — четырёхлучевая, как фирменный знак */
        for (i = 0; i < N; i++) {
          a = i / N * Math.PI * 2;
          var r = 0.30 + 0.70 * Math.pow(Math.abs(Math.cos(2 * a)), 1.7);
          star.push({
            tx: Math.cos(a) * r,
            ty: Math.sin(a) * r,
            tz: (Math.random() - 0.5) * 0.20 * (1.15 - r),
            x: (Math.random() - 0.5) * 6,
            y: (Math.random() - 0.5) * 6,
            z: (Math.random() - 0.5) * 6,
            hue: 265 - 78 * (i / N),
            tw: Math.random() * 6.283,
            s: 0.7 + Math.random() * 0.9
          });
        }

        /* два наклонных кольца-орбиты */
        for (var k = 0; k < 2; k++) {
          var rad = k === 0 ? 1.26 : 1.56;
          var tilt = k === 0 ? 1.18 : 1.44;
          var pts = [];
          for (var j = 0; j < RN; j++) {
            var aa = j / RN * Math.PI * 2;
            var yy = Math.sin(aa) * Math.cos(tilt) * rad;
            var zz = Math.sin(aa) * Math.sin(tilt) * rad;
            pts.push({
              x: Math.cos(aa) * rad, y: yy, z: zz,
              tw: Math.random() * 6.283,
              s: 0.5 + Math.random() * 0.5
            });
          }
          rings.push({ pts: pts, spin: k === 0 ? 0.42 : -0.30, phase: k * 1.7 });
        }

        /* фоновая пыль */
        for (var d = 0; d < DN; d++) {
          dust.push({
            x: (Math.random() - 0.5) * 3.6,
            y: (Math.random() - 0.5) * 3.6,
            z: (Math.random() - 0.5) * 3.6,
            s: 0.35 + Math.random() * 0.7,
            tw: Math.random() * 6.283,
            sp: 0.03 + Math.random() * 0.09
          });
        }
      }

      function resize() {
        DPR = Math.min(window.devicePixelRatio || 1, 2);
        W = window.innerWidth;
        H = window.innerHeight;
        cv.width = Math.round(W * DPR);
        cv.height = Math.round(H * DPR);
        cv.style.width = W + 'px';
        cv.style.height = H + 'px';
        ctx.setTransform(DPR, 0, 0, DPR, 0, 0);

        if (emblem) {
          var rc = emblem.getBoundingClientRect();
          CX = rc.left + rc.width / 2;
          CY = rc.top + rc.height / 2;
          R = Math.max(86, rc.width * 0.52);
        } else {
          CX = W / 2;
          CY = H * 0.34;
          R = Math.min(W, H) * 0.24;
        }
      }

      function proj(x, y, z) {
        var cy = Math.cos(gRY), sy = Math.sin(gRY);
        var x1 = x * cy + z * sy;
        var z1 = -x * sy + z * cy;
        var cx = Math.cos(gRX), sx = Math.sin(gRX);
        var y1 = y * cx - z1 * sx;
        var z2 = y * sx + z1 * cx;
        var sc = FOV / (FOV + z2);
        return { x: CX + x1 * sc * R, y: CY + y1 * sc * R, s: sc };
      }

      function drawScene(t, ease) {
        ctx.clearRect(0, 0, W, H);
        ctx.globalCompositeOperation = 'lighter';

        var cy = Math.cos(gRY), sy = Math.sin(gRY);
        var cx = Math.cos(gRX), sx = Math.sin(gRX);

        /* пыль */
        for (var d = 0; d < dust.length; d++) {
          var q0 = dust[d];
          var qd = proj(q0.x, q0.y, q0.z);
          if (qd.s <= 0.05) continue;
          var a0 = 0.10 + 0.16 * (0.5 + 0.5 * Math.sin(t * 1.6 + q0.tw));
          ctx.fillStyle = 'hsla(250,80%,78%,' + a0.toFixed(3) + ')';
          ctx.beginPath();
          ctx.arc(qd.x, qd.y, q0.s * qd.s * 1.6, 0, 6.283);
          ctx.fill();
        }

        /* пульсирующее ядро */
        var pulse = 0.5 + 0.5 * Math.sin(t * 1.15);
        var gr = ctx.createRadialGradient(CX, CY, 0, CX, CY, R * 1.18);
        gr.addColorStop(0, 'rgba(167,139,250,' + (0.13 + 0.07 * pulse).toFixed(3) + ')');
        gr.addColorStop(0.42, 'rgba(139,92,246,' + (0.05 + 0.03 * pulse).toFixed(3) + ')');
        gr.addColorStop(1, 'rgba(139,92,246,0)');
        ctx.fillStyle = gr;
        ctx.fillRect(CX - R * 1.18, CY - R * 1.18, R * 2.36, R * 2.36);

        /* звезда */
        for (var i = 0; i < star.length; i++) {
          var p = star[i];
          var ex = p.x + (p.tx - p.x) * ease;
          var ey = p.y + (p.ty - p.y) * ease;
          var ez = p.z + (p.tz - p.z) * ease;

          if (ease >= 0.999) {
            var br = 1 + 0.025 * Math.sin(t * 1.5 + p.tw);
            ex *= br; ey *= br; ez *= br;
          }

          var q = proj(ex, ey, ez);
          if (q.s <= 0.05) continue;

          var tw = 0.62 + 0.38 * Math.sin(t * 2.5 + p.tw);
          var hue = p.hue + 12 * Math.sin(t * 0.7 + p.tw);
          var size = p.s * q.s * (small ? 1.25 : 1);

          ctx.fillStyle = 'hsla(' + hue.toFixed(1) + ',92%,70%,' + (0.11 * tw).toFixed(3) + ')';
          ctx.beginPath();
          ctx.arc(q.x, q.y, size * 3.3, 0, 6.283);
          ctx.fill();

          ctx.fillStyle = 'hsla(' + hue.toFixed(1) + ',95%,76%,' + (0.80 * tw).toFixed(3) + ')';
          ctx.beginPath();
          ctx.arc(q.x, q.y, size, 0, 6.283);
          ctx.fill();
        }

        /* кольца */
        for (var k = 0; k < rings.length; k++) {
          var rg = rings[k];
          var ra = gRY + rg.phase + t * rg.spin;
          var rc = Math.cos(ra), rs = Math.sin(ra);
          for (var j = 0; j < rg.pts.length; j++) {
            var pt = rg.pts[j];
            var x1 = pt.x * rc + pt.z * rs;
            var z1 = -pt.x * rs + pt.z * rc;
            var y1 = pt.y * cx - z1 * sx;
            var z2 = pt.y * sx + z1 * cx;
            var sc = FOV / (FOV + z2);
            if (sc <= 0.05) continue;
            var px = CX + x1 * sc * R;
            var py = CY + y1 * sc * R;
            var rt = 0.45 + 0.55 * (0.5 + 0.5 * Math.sin(t * 2.2 + pt.tw));
            var rhue = k === 0 ? 190 : 265;
            ctx.fillStyle = 'hsla(' + rhue + ',90%,74%,' + (0.38 * rt).toFixed(3) + ')';
            ctx.beginPath();
            ctx.arc(px, py, pt.s * sc * (small ? 1.1 : 1.35), 0, 6.283);
            ctx.fill();
          }
        }

        ctx.globalCompositeOperation = 'source-over';
      }

      function frame(now) {
        var dt = Math.min(0.05, (now - last) / 1000);
        last = now;
        var t = (now - t0) / 1000;

        gRY += dt * 0.30;
        mx += (tmx - mx) * 0.05;
        my += (tmy - my) * 0.05;
        gRX = Math.sin(t * 0.33) * 0.14 + my * 0.42;

        var e = Math.min(1, Math.max(0, (t - 0.1) / 2.4));
        e = 1 - Math.pow(1 - e, 3);

        drawScene(t, e);

        requestAnimationFrame(frame);
      }

      function renderStatic() {
        gRY = 0.6;
        gRX = 0.16;
        drawScene(1.2, 1);
      }

      window.addEventListener('resize', function () {
        resize();
        if (reduced) renderStatic();
      }, { passive: true });
      window.addEventListener('scroll', function () {
        var rc = emblem && emblem.getBoundingClientRect();
        if (rc) { CX = rc.left + rc.width / 2; CY = rc.top + rc.height / 2; }
      }, { passive: true });

      doc.addEventListener('pointermove', function (e) {
        tmx = (e.clientX / window.innerWidth - 0.5) * 0.9;
        tmy = (e.clientY / window.innerHeight - 0.5) * 0.7;
      }, { passive: true });

      resize();
      build();

      if (reduced) {
        renderStatic();
      } else {
        requestAnimationFrame(frame);
      }
    })();
  }

  /* ============================================================
     2. Часы и «вы с нами»
     ============================================================ */
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  var clock = doc.getElementById('mtClock');
  var timer = doc.getElementById('mtTimer');
  var started = Date.now();

  function tick() {
    var d = new Date();
    if (clock) clock.textContent = pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
    if (timer) {
      var s = Math.floor((Date.now() - started) / 1000);
      timer.textContent = pad(Math.floor(s / 60)) + ':' + pad(s % 60);
    }
  }
  tick();
  setInterval(tick, 1000);

  /* ============================================================
     3. Печатающийся статус
     ============================================================ */
  var typing = doc.getElementById('mtTyping');
  if (typing && !reduced) {
    var msgs = [
      'поднимаем ауру',
      'шлифуем интерфейсы',
      'настраиваем магию',
      'проверяем каждую деталь',
      'скоро вернёмся'
    ];
    var mi = 0, ci = 0, removing = false;

    (function type() {
      var msg = msgs[mi];
      if (!removing) {
        ci++;
        typing.textContent = msg.slice(0, ci);
        if (ci >= msg.length) {
          removing = true;
          setTimeout(type, 1700);
          return;
        }
        setTimeout(type, 55 + Math.random() * 50);
      } else {
        ci--;
        typing.textContent = msg.slice(0, ci);
        if (ci <= 0) {
          removing = false;
          mi = (mi + 1) % msgs.length;
          setTimeout(type, 420);
          return;
        }
        setTimeout(type, 26);
      }
    })();
  }

  /* ============================================================
     4. Свечение за курсором
     ============================================================ */
  var cursor = doc.getElementById('mtCursor');
  if (cursor && !reduced) {
    var cxp = -1000, cyp = -1000, txp = -1000, typ = -1000, running = false;

    function glowLoop() {
      cxp += (txp - cxp) * 0.14;
      cyp += (typ - cyp) * 0.14;
      cursor.style.transform = 'translate3d(' + (cxp - 270) + 'px,' + (cyp - 270) + 'px,0)';
      requestAnimationFrame(glowLoop);
    }

    doc.addEventListener('pointermove', function (e) {
      txp = e.clientX;
      typ = e.clientY;
      cursor.style.opacity = '1';
      if (!running) {
        running = true;
        cxp = txp; cyp = typ;
        glowLoop();
      }
    }, { passive: true });
  }

  /* ============================================================
     5. Лёгкий 3D-наклон карточки входа и параллакс эмблемы
     ============================================================ */
  var card = doc.getElementById('mtLogin');
  var form = doc.getElementById('mtForm');
  var emblem = doc.getElementById('mtEmblem');

  if (card && form && !reduced) {
    card.addEventListener('pointermove', function (e) {
      var rc = card.getBoundingClientRect();
      var px = (e.clientX - rc.left) / rc.width - 0.5;
      var py = (e.clientY - rc.top) / rc.height - 0.5;
      form.style.transform = 'rotateX(' + (-py * 6).toFixed(2) + 'deg) rotateY(' + (px * 8).toFixed(2) + 'deg) translateZ(4px)';
    }, { passive: true });

    card.addEventListener('pointerleave', function () {
      form.style.transform = '';
    }, { passive: true });
  }

  if (emblem && !reduced) {
    doc.addEventListener('pointermove', function (e) {
      var px = (e.clientX / window.innerWidth - 0.5) * 14;
      var py = (e.clientY / window.innerHeight - 0.5) * 10;
      emblem.style.transform = 'translate3d(' + (-px).toFixed(1) + 'px,' + (-py).toFixed(1) + 'px,0)';
    }, { passive: true });
  }

  /* ============================================================
     6. Служебный вход: попап из футера
     ============================================================ */
  var modal = doc.getElementById('mtModal');
  var authBtn = doc.getElementById('mtAuthBtn');

  function mtOpen() {
    if (!modal) return;
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
    var f = modal.querySelector('input[name="email"]');
    if (f) setTimeout(function () { f.focus(); }, 80);
  }
  function mtClose() {
    if (!modal) return;
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
  }

  if (modal && authBtn) {
    authBtn.addEventListener('click', mtOpen);
    var closers = modal.querySelectorAll('[data-mt-close]');
    for (var i = 0; i < closers.length; i++) {
      closers[i].addEventListener('click', mtClose);
    }
    doc.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') mtClose();
    });
    if (modal.querySelector('.mt-alert')) mtOpen();
  }
})();
