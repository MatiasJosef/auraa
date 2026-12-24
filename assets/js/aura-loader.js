/* AURA ✦ — 3D particle intro: chaos → sphere → star → wordmark → burst */
(function () {
  'use strict';
  var root = document.documentElement;
  var box = document.getElementById('auraLoader');
  if (!box || !root.classList.contains('aura-boot')) { if (box) box.remove(); return; }

  var cv = document.getElementById('alCanvas');
  var ctx = cv.getContext('2d');
  var pctEl = box.querySelector('.al-pct b');
  var barEl = box.querySelector('.al-bar b');
  var stEl = box.querySelector('.al-status');
  var W = 0, H = 0, DPR = 1, R = 200, CX = 0, CY = 0;
  var small = Math.min(innerWidth, innerHeight) < 720;
  var N = small ? 750 : 1400;
  var FOV = 900;

  function resize() {
    DPR = Math.min(devicePixelRatio || 1, 2);
    W = innerWidth; H = innerHeight;
    cv.width = W * DPR; cv.height = H * DPR;
    ctx.setTransform(DPR, 0, 0, DPR, 0, 0);
    R = Math.min(W, H) * 0.30;
    CX = W / 2; CY = H * 0.46;
    fitTop();
  }
  resize();
  addEventListener('resize', resize);

  /* ---------- top hints: never let them overlap on narrow screens ---------- */
  function fitTop() {
    var tagEl = box.querySelector('.al-tag'), skipEl = box.querySelector('.al-skip');
    if (!tagEl || !skipEl) return;
    box.classList.remove('al-skip-short', 'al-skip-off');
    var gap = 14, a = tagEl.getBoundingClientRect(), b = skipEl.getBoundingClientRect();
    if (a.right + gap > b.left) { box.classList.add('al-skip-short'); b = skipEl.getBoundingClientRect(); }
    if (a.right + gap > b.left) box.classList.add('al-skip-off');
  }

  /* ---------- targets ---------- */
  var sphere = [], star = [], text = [], parts = [];
  var GA = Math.PI * (3 - Math.sqrt(5));
  for (var i = 0; i < N; i++) {
    var y = 1 - (i / (N - 1)) * 2, rad = Math.sqrt(1 - y * y), th = GA * i;
    sphere.push([Math.cos(th) * rad, y, Math.sin(th) * rad]);
    var a = Math.random() * Math.PI * 2;
    var rr = (0.2 + 0.8 * Math.pow(Math.abs(Math.cos(2 * a)), 3)) * (0.35 + 0.65 * Math.sqrt(Math.random()));
    star.push([Math.cos(a) * rr, Math.sin(a) * rr, (Math.random() - 0.5) * 0.34 * (1.15 - rr)]);
    parts.push({
      x: (Math.random() - 0.5) * 6, y: (Math.random() - 0.5) * 6, z: (Math.random() - 0.5) * 6,
      vx: 0, vy: 0, vz: 0,
      hue: 265 - 75 * (i / N), tw: Math.random() * 6.28, s: 0.7 + Math.random() * 0.9
    });
  }

  function sampleText() {
    var oc = document.createElement('canvas'), ow = 1000, oh = 260;
    oc.width = ow; oc.height = oh;
    var o = oc.getContext('2d');
    o.fillStyle = '#fff';
    o.font = '700 168px Unbounded, Manrope, sans-serif';
    o.textAlign = 'center'; o.textBaseline = 'middle';
    o.fillText('аура✦', ow / 2, oh / 2 + 8);
    var d = o.getImageData(0, 0, ow, oh).data, pts = [];
    for (var py = 0; py < oh; py += 4) for (var px = 0; px < ow; px += 4)
      if (d[(py * ow + px) * 4 + 3] > 120) pts.push([(px - ow / 2) / ow * 3.4, (py - oh / 2) / ow * 3.4, (Math.random() - 0.5) * 0.06]);
    if (!pts.length) return;
    for (var k = pts.length - 1; k > 0; k--) { var j = (Math.random() * (k + 1)) | 0, t = pts[k]; pts[k] = pts[j]; pts[j] = t; }
    text = [];
    for (var n = 0; n < N; n++) {
      var p = pts[n % pts.length];
      text.push([p[0] + (Math.random() - 0.5) * 0.012, p[1] + (Math.random() - 0.5) * 0.012, p[2]]);
    }
  }
  sampleText();
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(function () { if (!done) sampleText(); fitTop(); });

  /* ---------- progress ---------- */
  var p = 0, target = 0, loaded = false, done = false, skipping = false;
  var t0 = performance.now();
  addEventListener('load', function () { loaded = true; fitTop(); });
  if (document.readyState === 'complete') loaded = true;
  var msgs = [[0, 'загружаем сайт'], [0.34, 'готовим витрину'], [0.62, 'собираем страницы'], [0.86, 'почти готово']];
  var mi = -1;

  function finish() {
    if (done) return; done = true;
    try { sessionStorage.setItem('aura_intro', '1'); } catch (e) {}
    for (var i = 0; i < N; i++) {
      var q = parts[i], l = Math.hypot(q.x, q.y, q.z) || 1, f = 2.6 + Math.random() * 4;
      q.vx = q.x / l * f; q.vy = q.y / l * f; q.vz = q.z / l * f;
    }
    setTimeout(function () {
      box.classList.add('al-out');
      root.classList.add('aura-done');
      setTimeout(function () {
        root.classList.remove('aura-boot');
        box.remove();
        removeEventListener('resize', resize);
        /* Сообщаем странице: интро полностью завершено — можно «оживать». */
        try {
          var ev;
          try { ev = new Event('aura:intro-done'); }
          catch (e1) { ev = document.createEvent('Event'); ev.initEvent('aura:intro-done', true, true); }
          window.dispatchEvent(ev);
        } catch (e2) {}
      }, 1000);
    }, 420);
  }
  function skip() { skipping = true; }
  box.addEventListener('click', skip);
  addEventListener('keydown', function (e) { if (e.key === 'Escape' || e.key === 'Enter') skip(); });
  setTimeout(function () { skipping = true; }, 8000); /* hard failsafe */

  /* ---------- mouse parallax ---------- */
  var mx = 0, my = 0, tmx = 0, tmy = 0;
  addEventListener('pointermove', function (e) {
    tmx = (e.clientX / W - 0.5) * 0.7; tmy = (e.clientY / H - 0.5) * 0.5;
  });

  function ss(a, b, x) { x = Math.min(1, Math.max(0, (x - a) / (b - a))); return x * x * (3 - 2 * x); }

  /* ---------- loop ---------- */
  var rotY = 0, last = t0, alpha = 1;
  function frame(now) {
    if (!document.body.contains(box)) return;
    var dt = Math.min(0.05, (now - last) / 1000); last = now;
    var el = (now - t0) / 1000;

    target = skipping ? 1 : Math.min(loaded && el > 2.6 ? 1 : 0.9, el / 3.4 * 0.92 + (loaded ? 0.08 : 0));
    p += (target - p) * (1 - Math.exp(-dt * (skipping ? 6 : 2.2)));
    if (p > 0.994 && target === 1) { p = 1; finish(); }

    var t1 = ss(0.30, 0.58, p), t2 = ss(0.60, 0.86, p);
    var spin = (0.55 + 0.5 * t1) * (1 - t2);
    rotY += dt * spin;
    if (t2 > 0.5) { var near = Math.round(rotY / (Math.PI * 2)) * Math.PI * 2; rotY += (near - rotY) * (1 - Math.exp(-dt * 5)); }
    mx += (tmx - mx) * 0.05; my += (tmy - my) * 0.05;
    var ry = rotY + mx * (1 - t2 * 0.6), rx = Math.sin(el * 0.4) * 0.18 * (1 - t2) + my * (1 - t2 * 0.6);
    var cy = Math.cos(ry), sy = Math.sin(ry), cx = Math.cos(rx), sx = Math.sin(rx);
    var k = 1 - Math.exp(-dt * 5.5);

    if (done) alpha = Math.max(0, alpha - dt * 1.5);
    ctx.clearRect(0, 0, W, H);
    ctx.globalCompositeOperation = 'lighter';

    for (var i = 0; i < N; i++) {
      var q = parts[i], s0 = sphere[i], s1 = star[i], s2 = text[i] || s1;
      var tx = s0[0] + (s1[0] - s0[0]) * t1, ty = s0[1] + (s1[1] - s0[1]) * t1, tz = s0[2] + (s1[2] - s0[2]) * t1;
      tx += (s2[0] - tx) * t2; ty += (s2[1] - ty) * t2; tz += (s2[2] - tz) * t2;
      if (done) { q.x += q.vx * dt; q.y += q.vy * dt; q.z += q.vz * dt; }
      else { q.x += (tx - q.x) * k; q.y += (ty - q.y) * k; q.z += (tz - q.z) * k; }

      var X = q.x * R, Y = q.y * R, Z = q.z * R;
      var x1 = X * cy + Z * sy, z1 = -X * sy + Z * cy;
      var y1 = Y * cx - z1 * sx, z2 = Y * sx + z1 * cx;
      var sc = FOV / (FOV + z2);
      if (sc <= 0.05) continue;
      var px = CX + x1 * sc, py = CY + y1 * sc;
      var tw = 0.72 + 0.28 * Math.sin(el * 3 + q.tw);
      var hue = q.hue + 14 * Math.sin(el * 0.8 + q.tw);
      var size = q.s * sc * (small ? 1.5 : 1.7);
      ctx.fillStyle = 'hsla(' + hue + ',90%,66%,' + (0.10 * alpha * tw) + ')';
      ctx.beginPath(); ctx.arc(px, py, size * 3.2, 0, 6.283); ctx.fill();
      ctx.fillStyle = 'hsla(' + hue + ',95%,74%,' + (0.9 * alpha * tw) + ')';
      ctx.beginPath(); ctx.arc(px, py, size, 0, 6.283); ctx.fill();
    }

    /* center glow while star forms */
    var g = t1 * (1 - t2) * 0.5 + (done ? alpha * 0.4 : 0);
    if (g > 0.02) {
      var gr = ctx.createRadialGradient(CX, CY, 0, CX, CY, R * 1.2);
      gr.addColorStop(0, 'rgba(167,139,250,' + 0.35 * g + ')');
      gr.addColorStop(1, 'rgba(167,139,250,0)');
      ctx.fillStyle = gr; ctx.fillRect(CX - R * 1.2, CY - R * 1.2, R * 2.4, R * 2.4);
    }

    var pc = Math.round(p * 100);
    pctEl.textContent = pc;
    barEl.style.transform = 'scaleX(' + p + ')';
    var mm = 0; for (var m = 0; m < msgs.length; m++) if (p >= msgs[m][0]) mm = m;
    if (mm !== mi) { mi = mm; stEl.style.opacity = 0; setTimeout(function () { stEl.textContent = msgs[mi][1]; stEl.style.opacity = 1; }, 160); }

    if (alpha > 0 || !done) requestAnimationFrame(frame);
  }
  requestAnimationFrame(frame);
})();
