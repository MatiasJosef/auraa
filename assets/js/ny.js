(() => {
  const saved = (() => { try { return localStorage.getItem('aura_ny'); } catch (e) { return null; } })();
  if (saved === '0') document.body.classList.remove('ny');

  const toggle = document.getElementById('nyToggle');
  const garland = document.getElementById('nyGarland');
  const snowCv = document.getElementById('nySnow');
  const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const on = () => document.body.classList.contains('ny');

  let flakes = [], raf = null, W = 0, H = 0, ctx = null, tPrev = 0;
  const newFlake = anyY => {
    const r = .9 + Math.random() * 2.4;
    return {
      x: Math.random() * W, y: anyY ? Math.random() * H : -8, r,
      s: .35 + r * .3 + Math.random() * .5,
      ph: Math.random() * Math.PI * 2, sw: .4 + Math.random() * .9,
      o: .25 + Math.random() * .55, star: r > 2.7 && Math.random() < .4
    };
  };
  function sizeSnow() {
    if (!snowCv) return;
    const dpr = Math.min(devicePixelRatio || 1, 2);
    W = innerWidth; H = innerHeight;
    snowCv.width = W * dpr; snowCv.height = H * dpr;
    ctx = snowCv.getContext('2d');
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    flakes = Array.from({ length: Math.min(110, Math.round(W / 12)) }, () => newFlake(true));
  }
  function drawStar(f) {
    const light = document.documentElement.getAttribute('data-theme') === 'light';
    ctx.strokeStyle = light ? '#7fb0d8' : '#dff0ff'; ctx.lineWidth = 1;
    ctx.beginPath();
    for (let i = 0; i < 6; i++) {
      const a = f.ph * .4 + i * Math.PI / 3;
      ctx.moveTo(f.x, f.y);
      ctx.lineTo(f.x + Math.cos(a) * f.r * 2.1, f.y + Math.sin(a) * f.r * 2.1);
    }
    ctx.stroke();
  }
  function tick(now) {
    raf = requestAnimationFrame(tick);
    const dt = Math.min(40, now - (tPrev || now)); tPrev = now;
    ctx.clearRect(0, 0, W, H);
    const light = document.documentElement.getAttribute('data-theme') === 'light';
    const snowFill = light ? '#9cc2e2' : '#eaf6ff';
    const wind = Math.sin(now / 9000) * .35;
    for (const f of flakes) {
      f.y += f.s * dt / 16.7;
      f.ph += .0022 * dt;
      f.x += (Math.sin(f.ph) * f.sw + wind) * dt / 16.7;
      if (f.y > H + 10) Object.assign(f, newFlake(false));
      if (f.x > W + 12) f.x = -10; else if (f.x < -12) f.x = W + 10;
      ctx.globalAlpha = f.o;
      if (f.star) drawStar(f);
      else { ctx.beginPath(); ctx.arc(f.x, f.y, f.r, 0, 6.2832); ctx.fillStyle = snowFill; ctx.fill(); }
    }
    ctx.globalAlpha = 1;
  }
  function startSnow() {
    if (!snowCv || reduced || raf) return;
    if (!ctx) sizeSnow();
    tPrev = 0;
    raf = requestAnimationFrame(tick);
  }
  function stopSnow() {
    if (raf) { cancelAnimationFrame(raf); raf = null; }
    if (ctx) ctx.clearRect(0, 0, W, H);
  }

  const COLS = ['#8b5cf6', '#22d3ee', '#fbbf24', '#fb7185', '#34d399'];
  function buildGarland() {
    if (!garland) return;
    const w = Math.max(innerWidth, 320), seg = 158, sag = 21, top = 3;
    const h = top + sag + 18;
    let wire = `M0 ${top}`, bulbs = '', bi = 0;
    for (let x0 = 0; x0 < w; x0 += seg) {
      wire += ` Q ${(x0 + seg / 2).toFixed(1)} ${top + sag * 2} ${x0 + seg} ${top}`;
      for (const t of [.22, .5, .78]) {
        const bx = x0 + seg * t;
        if (bx > w + 4) continue;
        const by = top + 4 * sag * t * (1 - t);
        const col = COLS[bi % COLS.length];
        const dl = ((bi * .37) % 2.6).toFixed(2);
        bulbs += `<line class="ny-stem" x1="${bx.toFixed(1)}" y1="${by.toFixed(1)}" x2="${bx.toFixed(1)}" y2="${(by + 4.5).toFixed(1)}"/>` +
          `<circle class="ny-bulb" cx="${bx.toFixed(1)}" cy="${(by + 8).toFixed(1)}" r="3.4" fill="${col}" style="color:${col};animation-delay:-${dl}s"/>`;
        bi++;
      }
    }
    garland.style.height = h + 'px';
    garland.innerHTML = `<svg viewBox="0 0 ${w} ${h}" preserveAspectRatio="none" aria-hidden="true"><path class="ny-wire" d="${wire}"/>${bulbs}</svg>`;
  }

  function applyBtn() {
    if (!toggle) return;
    toggle.setAttribute('aria-pressed', String(on()));
    toggle.title = on() ? 'Выключить новогоднее оформление' : 'Включить новогоднее оформление';
  }
  if (toggle) {
    toggle.addEventListener('click', () => {
      const nowOn = document.body.classList.toggle('ny');
      try { localStorage.setItem('aura_ny', nowOn ? '1' : '0'); } catch (e) {}
      applyBtn();
      if (nowOn) { buildGarland(); startSnow(); } else { stopSnow(); }
    });
  }

  let rsz = null;
  addEventListener('resize', () => {
    clearTimeout(rsz);
    rsz = setTimeout(() => { if (on()) buildGarland(); if (ctx) sizeSnow(); }, 180);
  }, { passive: true });
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) stopSnow();
    else if (on()) startSnow();
  });

  applyBtn();
  if (on()) { buildGarland(); startSnow(); }
})();
