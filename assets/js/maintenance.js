/* ============================================================
   AURA ✦ — заглушка «Технические работы»
   3D-звезда из частиц, кольца, живой статус, параллакс
   ============================================================ */
(function () {
  'use strict';

  var doc = document;
  var reduced = !!(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches);

  /* ============================================================
     0. Связка с загрузочным экраном (intro)
     На странице тех. работ ВАУ-заставка проигрывается всегда.
     Тяжёлые анимации (3D-звезда, печатающийся статус, игра)
     ждут её финала и стартуют ровно в момент «оживания»
     страницы. Без интро (reduced-motion) — запускаются сразу.
     ============================================================ */
  var mtRoot = doc.documentElement;
  var introReady = !(mtRoot && mtRoot.classList && mtRoot.classList.contains('aura-boot'));
  var introQueue = [];
  function whenIntroReady(fn) {
    if (introReady) { fn(); return; }
    introQueue.push(fn);
  }
  (function () {
    if (introReady) return;
    var fired = false;
    function go() {
      if (fired) return;
      fired = true;
      introReady = true;
      try { window.removeEventListener('aura:intro-done', go); } catch (e) {}
      var q = introQueue; introQueue = [];
      for (var i = 0; i < q.length; i++) { try { q[i](); } catch (e) {} }
    }
    window.addEventListener('aura:intro-done', go);
    /* страховка: если событие не пришло — следим за классом на <html> */
    var iv = setInterval(function () {
      if (!mtRoot.classList.contains('aura-boot')) { clearInterval(iv); go(); }
    }, 120);
  })();

  /* ============================================================
     1. Canvas: 3D-звезда + орбиты + пыль
     ============================================================ */
  var cv = doc.getElementById('mtCanvas');
  if (cv && cv.getContext) {
    whenIntroReady(function () {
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
    });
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
      'обновляем сайт',
      'проверяем страницы',
      'заканчиваем работы',
      'проверяем каждую деталь',
      'скоро вернёмся'
    ];
    var mi = 0, ci = 0, removing = false;

    whenIntroReady(function () {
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
    });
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

  /* ============================================================
     7. Мини-игра «Аура-раннер» — в духе динозаврика Chrome
     ============================================================ */
  var gcv = doc.getElementById('mtGameCanvas');
  if (gcv && gcv.getContext) {
    (function () {
      var ctx = gcv.getContext('2d', { alpha: true });
      if (!ctx) return;

      var scoreEl   = doc.getElementById('mtGameScore');
      var bestEl    = doc.getElementById('mtGameBest');
      var restartEl = doc.getElementById('mtGameRestart');
      var BEST_KEY  = 'aura_mt_best';

      var best = 0;
      try { best = parseInt(localStorage.getItem(BEST_KEY) || '0', 10) || 0; } catch (e) {}
      if (bestEl) bestEl.textContent = String(best);

      var W = 0, H = 0, DPR = 1, S = 1, GROUND = 0, PCX = 0;
      var PW = 22, PH = 24, STAR_R = 13;
      var GRAV = 2300, JUMP_V = 600;

      var state = 'idle';                       /* idle | run | over */
      var time = 0, last = 0, raf = 0;
      var hidden = false, onScreen = true;

      var speed = 320, baseSpeed = 320, maxSpeed = 700;
      var dist = 0, score = 0, orbScore = 0, finalScore = 0;
      var jumpH = 0, vy = 0, onGround = true, holdJump = false, pRot = 0;
      var spawnIn = 0, orbIn = 0, groundOff = 0, overAt = -10;
      var obstacles = [], orbs = [], sparks = [], stars = [];

      function rnd(a, b) { return a + Math.random() * (b - a); }

      /* ---------- размеры ---------- */
      function resize() {
        var rc = gcv.getBoundingClientRect();
        W = Math.max(240, Math.round(rc.width || 640));
        H = Math.max(110, Math.round(rc.height || 160));
        DPR = Math.min(window.devicePixelRatio || 1, 2);
        gcv.width = Math.round(W * DPR);
        gcv.height = Math.round(H * DPR);
        ctx.setTransform(DPR, 0, 0, DPR, 0, 0);

        S = Math.max(0.78, Math.min(1.12, H / 160));
        GROUND = Math.round(H - 26 * S);
        PCX = Math.round(W * 0.16);
        PW = 22 * S; PH = 24 * S; STAR_R = 13 * S;
        GRAV = 2300 * S; JUMP_V = 600 * S;
        baseSpeed = Math.max(235, Math.min(440, W * 0.5));
        maxSpeed = baseSpeed * 2.15;

        stars = [];
        for (var i = 0; i < 22; i++) {
          stars.push({
            x: Math.random() * W,
            y: Math.random() * Math.max(20, GROUND - 30 * S),
            r: 0.5 + Math.random() * 1.1,
            tw: Math.random() * 6.283
          });
        }
        draw();
      }

      /* ---------- цикл ---------- */
      function ensureLoop() {
        if (raf || hidden || !onScreen) return;
        last = performance.now();
        raf = requestAnimationFrame(frame);
      }
      function stopLoop() {
        if (raf) { cancelAnimationFrame(raf); raf = 0; }
      }
      function syncLoop() {
        if (!introReady || hidden || !onScreen || (state === 'idle' && reduced)) { stopLoop(); return; }
        ensureLoop();
      }

      /* ---------- управление состоянием ---------- */
      function start() {
        state = 'run';
        score = 0; orbScore = 0; dist = 0; finalScore = 0;
        jumpH = 0; vy = 0; onGround = true; holdJump = false; pRot = 0;
        speed = baseSpeed; groundOff = 0;
        spawnIn = speed * 0.9 + 130 * S;
        orbIn = 0.8;
        obstacles.length = 0; orbs.length = 0; sparks.length = 0;
        if (scoreEl) scoreEl.textContent = '0';
        ensureLoop();
      }

      function jump() {
        if (state !== 'run' || !onGround) return;
        vy = JUMP_V; onGround = false; holdJump = true;
        puff(PCX, GROUND, 265, 7);
      }

      function die() {
        if (state !== 'run') return;
        state = 'over'; overAt = time; finalScore = score;
        var cx = PCX, cy = GROUND - jumpH - PH / 2;
        puff(cx, cy, 265, 18);
        puff(cx, cy, 190, 10);
        if (score > best) {
          best = score;
          try { localStorage.setItem(BEST_KEY, String(best)); } catch (e) {}
          if (bestEl) bestEl.textContent = String(best);
        }
      }

      /* ---------- частицы ---------- */
      function puff(x, y, hue, n) {
        for (var i = 0; i < n; i++) {
          if (sparks.length > 140) return;
          var a = Math.random() * 6.283, sp = rnd(30, 150) * S;
          sparks.push({
            x: x, y: y,
            vx: Math.cos(a) * sp, vy: Math.sin(a) * sp - 30 * S,
            life: rnd(0.3, 0.75), max: 0.75,
            hue: hue + rnd(-24, 24), size: rnd(1.1, 2.4) * S
          });
        }
      }

      /* ---------- препятствия и искры ---------- */
      function spawnObstacle() {
        var cluster = Math.random() > 0.72;
        obstacles.push({
          x: W + 24,
          w: (cluster ? rnd(26, 34) : rnd(14, 20)) * S,
          h: (cluster ? rnd(30, 40) : rnd(24, 42)) * S,
          cluster: cluster
        });
      }
      function spawnOrbs() {
        var n = Math.random() > 0.55 ? 3 : 1;
        var top = rnd(44, 86) * S, gap = 30 * S;
        for (var i = 0; i < n; i++) {
          var arch = n > 1 ? Math.sin((i / (n - 1)) * Math.PI) * 16 * S : 0;
          orbs.push({ x: W + 30 + i * gap, y: GROUND - top - arch, t: Math.random() * 6.283 });
        }
      }
      function playerBox() {
        var top = GROUND - jumpH - PH;
        return {
          l: PCX - PW / 2 + 5 * S, r: PCX + PW / 2 - 5 * S,
          t: top + 4 * S, b: top + PH - 3 * S,
          cx: PCX, cy: top + PH / 2
        };
      }

      /* ---------- физика и логика ---------- */
      function update(dt) {
        var i;

        if (state === 'run') {
          speed = Math.min(maxSpeed, speed + 9 * dt);
          dist += speed * dt;
          groundOff += speed * dt;

          if (!onGround) {
            vy -= (holdJump && vy > 0 ? GRAV * 0.78 : GRAV) * dt;
            jumpH += vy * dt;
            if (jumpH <= 0) {
              jumpH = 0; vy = 0; onGround = true; holdJump = false;
              puff(PCX, GROUND, 265, 5);
            }
            if (sparks.length < 90) {
              sparks.push({
                x: PCX + rnd(-4, 4) * S, y: GROUND - jumpH - PH / 2 + rnd(-5, 5) * S,
                vx: -speed * 0.16 + rnd(-12, 12), vy: rnd(-8, 22),
                life: rnd(0.16, 0.34), max: 0.34,
                hue: rnd(185, 280), size: rnd(0.9, 1.9) * S
              });
            }
          }
          if (onGround) pRot += (Math.sin(time * 2.2) * 0.16 - pRot) * Math.min(1, dt * 9);
          else pRot += 5.4 * dt;

          var pb = playerBox();

          spawnIn -= speed * dt;
          if (spawnIn <= 0) {
            spawnObstacle();
            spawnIn = speed * (0.82 + Math.random() * 0.5) + 70 * S;
          }
          orbIn -= dt;
          if (orbIn <= 0) { spawnOrbs(); orbIn = rnd(1.5, 3.1); }

          for (i = obstacles.length - 1; i >= 0; i--) {
            var o = obstacles[i];
            o.x -= speed * dt;
            if (o.x + o.w < -24) { obstacles.splice(i, 1); continue; }
            if (pb.r > o.x + 3 * S && pb.l < o.x + o.w - 3 * S && pb.b > GROUND - o.h * 0.9) {
              die();
              return;
            }
          }

          for (i = orbs.length - 1; i >= 0; i--) {
            var b = orbs[i];
            b.x -= speed * dt; b.t += dt;
            if (b.x < -28) { orbs.splice(i, 1); continue; }
            if (Math.abs(b.x - pb.cx) < 17 * S && Math.abs(b.y - pb.cy) < 19 * S) {
              orbs.splice(i, 1); orbScore += 5;
              puff(b.x, b.y, 190, 10);
            }
          }

          score = Math.floor(dist / 12) + orbScore;
          if (scoreEl) scoreEl.textContent = String(score);
        }

        for (i = sparks.length - 1; i >= 0; i--) {
          var s = sparks[i];
          s.life -= dt;
          if (s.life <= 0) { sparks.splice(i, 1); continue; }
          s.x += s.vx * dt; s.y += s.vy * dt;
          s.vy += 560 * S * dt;
          s.vx *= 1 - Math.min(0.9, 1.8 * dt);
        }
      }

      /* ---------- отрисовка ---------- */
      function drawObstacle(o) {
        var x = o.x, w = o.w, h = o.h, k = w * 0.52;
        var lg = ctx.createLinearGradient(0, GROUND - h, 0, GROUND);
        lg.addColorStop(0, 'rgba(196,181,253,.94)');
        lg.addColorStop(.45, 'rgba(139,92,246,.74)');
        lg.addColorStop(1, 'rgba(34,211,238,.4)');

        ctx.save();
        ctx.shadowColor = 'rgba(139,92,246,.75)';
        ctx.shadowBlur = 12;
        ctx.fillStyle = lg;
        ctx.beginPath();
        ctx.moveTo(x, GROUND);
        if (!o.cluster) {
          ctx.lineTo(x + w * 0.22, GROUND - h * 0.68);
          ctx.lineTo(x + w * 0.5, GROUND - h);
          ctx.lineTo(x + w * 0.78, GROUND - h * 0.68);
        } else {
          ctx.lineTo(x + k * 0.3, GROUND - h * 0.62);
          ctx.lineTo(x + k * 0.56, GROUND - h * 0.86);
          ctx.lineTo(x + k * 0.9, GROUND - h * 0.5);
          ctx.lineTo(x + k * 1.2, GROUND - h);
          ctx.lineTo(x + k * 1.62, GROUND - h * 0.55);
          ctx.lineTo(x + w, GROUND - h * 0.3);
        }
        ctx.lineTo(x + w, GROUND);
        ctx.closePath();
        ctx.fill();
        ctx.restore();

        ctx.save();
        ctx.strokeStyle = 'rgba(233,213,255,.55)';
        ctx.lineWidth = 1.1;
        ctx.beginPath();
        if (!o.cluster) {
          ctx.moveTo(x + w * 0.5, GROUND - h);
          ctx.lineTo(x + w * 0.78, GROUND - h * 0.68);
        } else {
          ctx.moveTo(x + k * 1.2, GROUND - h);
          ctx.lineTo(x + k * 1.62, GROUND - h * 0.55);
        }
        ctx.stroke();
        ctx.restore();
      }

      function drawStar(cx, cy, R, rot) {
        var gr = ctx.createRadialGradient(cx, cy, 0, cx, cy, R * 2.7);
        gr.addColorStop(0, 'rgba(196,181,253,.5)');
        gr.addColorStop(.42, 'rgba(139,92,246,.24)');
        gr.addColorStop(1, 'rgba(139,92,246,0)');
        ctx.fillStyle = gr;
        ctx.beginPath(); ctx.arc(cx, cy, R * 2.7, 0, 6.283); ctx.fill();

        var lg = ctx.createLinearGradient(cx - R, cy - R, cx + R, cy + R);
        lg.addColorStop(0, '#ffffff');
        lg.addColorStop(.45, '#c4b5fd');
        lg.addColorStop(1, '#22d3ee');
        ctx.save();
        ctx.shadowColor = 'rgba(139,92,246,.9)';
        ctx.shadowBlur = 14;
        ctx.fillStyle = lg;
        ctx.beginPath();
        for (var i = 0; i < 8; i++) {
          var a = rot + i * Math.PI / 4;
          var rr = (i % 2 === 0) ? R : R * 0.34;
          var px = cx + Math.cos(a) * rr, py = cy + Math.sin(a) * rr;
          if (i === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py);
        }
        ctx.closePath();
        ctx.fill();
        ctx.restore();
      }

      function centerText(txt, x, y, font, color, glow) {
        ctx.save();
        ctx.font = font;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        if (glow) { ctx.shadowColor = glow; ctx.shadowBlur = 16; }
        ctx.fillStyle = color;
        ctx.fillText(txt, x, y);
        ctx.restore();
      }

      function drawIdle() {
        var fs = Math.max(11, Math.min(15, W * 0.022));
        var y = Math.round(H * 0.36);
        var pulse = reduced ? 0.9 : 0.72 + 0.28 * Math.sin(time * 2.4);
        centerText('нажми, чтобы играть', W / 2, y,
          '600 ' + fs + 'px Unbounded, Manrope, sans-serif',
          'rgba(242,242,248,' + pulse.toFixed(3) + ')', 'rgba(139,92,246,.85)');
        centerText('пробел / клик / тап — прыжок', W / 2, y + fs + 12,
          '600 ' + Math.max(9, fs - 3) + 'px Manrope, system-ui, sans-serif', 'rgba(154,154,176,.95)');
      }

      function drawOver() {
        ctx.fillStyle = 'rgba(6,6,13,.66)';
        ctx.fillRect(0, 0, W, H);

        var fs = Math.max(14, Math.min(21, W * 0.031));
        var y = Math.round(H * 0.34);

        var lg = ctx.createLinearGradient(W * 0.28, 0, W * 0.72, 0);
        lg.addColorStop(0, '#fbfaff');
        lg.addColorStop(.5, '#c4b5fd');
        lg.addColorStop(1, '#22d3ee');
        ctx.save();
        ctx.font = '700 ' + fs + 'px Unbounded, Manrope, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.shadowColor = 'rgba(139,92,246,.8)';
        ctx.shadowBlur = 18;
        ctx.fillStyle = lg;
        ctx.fillText('игра окончена', W / 2, y);
        ctx.restore();

        centerText('счёт ' + finalScore + '  ·  рекорд ' + best, W / 2, y + fs + 13,
          '700 ' + Math.max(10, fs - 5) + 'px Manrope, system-ui, sans-serif', 'rgba(196,181,253,.95)');

        var blink = reduced ? 0.85 : 0.55 + 0.45 * Math.sin(time * 3.2);
        centerText('нажми или пробел — ещё раз', W / 2, y + fs * 2 + 22,
          '600 ' + Math.max(9, fs - 7) + 'px Manrope, system-ui, sans-serif',
          'rgba(154,154,176,' + blink.toFixed(3) + ')');
      }

      function draw() {
        var i;
        ctx.clearRect(0, 0, W, H);

        /* далёкие звёзды */
        for (i = 0; i < stars.length; i++) {
          var st = stars[i];
          var sa = 0.16 + 0.24 * (0.5 + 0.5 * Math.sin(time * 1.4 + st.tw));
          ctx.fillStyle = 'rgba(196,181,253,' + sa.toFixed(3) + ')';
          ctx.beginPath(); ctx.arc(st.x, st.y, st.r, 0, 6.283); ctx.fill();
        }

        /* движущаяся сетка */
        var step = 48 * S, off = groundOff % step;
        ctx.strokeStyle = 'rgba(139,92,246,.09)';
        ctx.lineWidth = 1;
        ctx.beginPath();
        for (var gx = -off; gx < W + step; gx += step) {
          ctx.moveTo(gx, 0); ctx.lineTo(gx, GROUND);
        }
        ctx.stroke();

        /* свечение у горизонта */
        var hg = ctx.createLinearGradient(0, GROUND - 46 * S, 0, GROUND);
        hg.addColorStop(0, 'rgba(139,92,246,0)');
        hg.addColorStop(1, 'rgba(139,92,246,.17)');
        ctx.fillStyle = hg;
        ctx.fillRect(0, GROUND - 46 * S, W, 46 * S);

        /* земля */
        var gl = ctx.createLinearGradient(0, 0, W, 0);
        gl.addColorStop(0, 'rgba(139,92,246,.25)');
        gl.addColorStop(.55, 'rgba(139,92,246,.85)');
        gl.addColorStop(1, 'rgba(34,211,238,.9)');
        ctx.fillStyle = gl;
        ctx.fillRect(0, GROUND, W, 2);
        ctx.fillStyle = 'rgba(6,6,13,.6)';
        ctx.fillRect(0, GROUND + 2, W, Math.max(0, H - GROUND - 2));

        /* осколки */
        for (i = 0; i < obstacles.length; i++) drawObstacle(obstacles[i]);

        /* искры-собирашки */
        for (i = 0; i < orbs.length; i++) {
          var b = orbs[i];
          var pul = 0.5 + 0.5 * Math.sin(time * 4 + b.t);
          var og = ctx.createRadialGradient(b.x, b.y, 0, b.x, b.y, 15 * S);
          og.addColorStop(0, 'rgba(103,232,249,' + (0.5 + 0.25 * pul).toFixed(3) + ')');
          og.addColorStop(1, 'rgba(34,211,238,0)');
          ctx.fillStyle = og;
          ctx.beginPath(); ctx.arc(b.x, b.y, 15 * S, 0, 6.283); ctx.fill();
          ctx.fillStyle = 'rgba(224,252,255,.95)';
          ctx.beginPath(); ctx.arc(b.x, b.y, 3.2 * S + pul * 0.8 * S, 0, 6.283); ctx.fill();
        }

        /* частицы */
        ctx.save();
        ctx.globalCompositeOperation = 'lighter';
        for (i = 0; i < sparks.length; i++) {
          var sp = sparks[i];
          var k = Math.max(0, sp.life / sp.max);
          ctx.fillStyle = 'hsla(' + sp.hue.toFixed(0) + ',95%,74%,' + (0.85 * k).toFixed(3) + ')';
          ctx.beginPath(); ctx.arc(sp.x, sp.y, sp.size * (0.4 + 0.6 * k), 0, 6.283); ctx.fill();
        }
        ctx.restore();

        /* игрок — звезда */
        var bob = (state === 'idle' && !reduced) ? Math.sin(time * 2.2) * 2.2 * S : 0;
        drawStar(PCX, GROUND - jumpH - PH / 2 + bob, STAR_R, pRot);

        if (state === 'idle') drawIdle();
        else if (state === 'over') drawOver();
      }

      function frame(now) {
        raf = 0;
        if (hidden || !onScreen) return;
        var dt = (now - last) / 1000;
        last = now;
        if (!(dt > 0)) dt = 0.016;
        if (dt > 0.05) dt = 0.05;
        time += dt;
        update(dt);
        draw();
        if (state !== 'idle' || !reduced) raf = requestAnimationFrame(frame);
      }

      /* ---------- ввод ---------- */
      function press(e) {
        if (e && e.preventDefault) e.preventDefault();
        try { gcv.focus({ preventScroll: true }); } catch (err) { try { gcv.focus(); } catch (e2) {} }
        if (state === 'idle') { start(); jump(); return; }
        if (state === 'over') {
          if (time - overAt > 0.45) { start(); jump(); }
          return;
        }
        jump();
      }
      function release() { holdJump = false; }

      if (window.PointerEvent) {
        gcv.addEventListener('pointerdown', press);
        gcv.addEventListener('pointerleave', release);
        window.addEventListener('pointerup', release, { passive: true });
        window.addEventListener('pointercancel', release, { passive: true });
      } else {
        gcv.addEventListener('mousedown', press);
        gcv.addEventListener('touchstart', press, { passive: false });
        window.addEventListener('mouseup', release, { passive: true });
        window.addEventListener('touchend', release, { passive: true });
        window.addEventListener('touchcancel', release, { passive: true });
      }
      gcv.addEventListener('contextmenu', function (e) { e.preventDefault(); });

      function keyName(e) {
        var k = e.code || e.key || '';
        if (k === ' ') k = 'Space';
        else if (k === 'Up') k = 'ArrowUp';
        else if (k === 'w' || k === 'W' || k === 'ц' || k === 'Ц') k = 'KeyW';
        else if (k === 'r' || k === 'R' || k === 'к' || k === 'К') k = 'KeyR';
        return k;
      }

      gcv.addEventListener('keydown', function (e) {
        var k = keyName(e);
        if (k === 'Space' || k === 'ArrowUp' || k === 'KeyW' || k === 'Enter') {
          e.preventDefault();
          if (e.repeat) return;
          if (state === 'over') {
            if (time - overAt > 0.45) { start(); jump(); }
            return;
          }
          if (state === 'idle') start();
          jump();
          holdJump = true;
        } else if (k === 'KeyR') {
          e.preventDefault();
          start();
        }
      });
      gcv.addEventListener('keyup', function (e) {
        var k = keyName(e);
        if (k === 'Space' || k === 'ArrowUp' || k === 'KeyW' || k === 'Enter') holdJump = false;
      });

      if (restartEl) {
        restartEl.addEventListener('click', function () {
          start();
          try { gcv.focus({ preventScroll: true }); } catch (err) {}
        });
      }

      /* ---------- паузы, видимость, ресайз ---------- */
      doc.addEventListener('visibilitychange', function () {
        hidden = doc.hidden;
        syncLoop();
      });
      if (window.IntersectionObserver) {
        try {
          new IntersectionObserver(function (ents) {
            onScreen = ents[0].isIntersecting;
            syncLoop();
          }, { threshold: 0.05 }).observe(gcv);
        } catch (e) {}
      }
      window.addEventListener('resize', function () {
        resize();
        if (introReady) syncLoop();
      }, { passive: true });
      if (doc.fonts && doc.fonts.ready) {
        doc.fonts.ready.then(function () { if (introReady && state === 'idle') draw(); });
      }

      whenIntroReady(function () {
        resize();
        syncLoop();
      });
    })();
  }
})();
