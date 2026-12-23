(() => {
  'use strict';
  const D = window.__AURA__ || { products: [], salesOpen: true, vk: 'https://vk.com/aurasites', pauseMsg: 'Заказы временно не принимаются', siteUrl: '' };
  const TXT = Object.assign({
    toast_copied: '✦ Открываю ВКонтакте — сообщение скопировано, просто вставьте его в чат',
    toast_nocopy: '✦ Открываю ВКонтакте — напишите, какой сайт вам понравился',
    toast_pause_cat: '— каталог и демо открыты, загляните чуть позже',
    toast_pause_btn: '— напишите мне позже, я вернусь!',
    msg_custom: 'Здравствуйте! Хочу заказать сайт. Моя идея: ',
    msg_buy: 'Здравствуйте! Хочу купить сайт «{title}» за {price} с {site}',
    ny_toast_on: '🎄 Новогоднее оформление включено — с наступающим!',
    ny_toast_off: '❄ Новогоднее оформление выключено',
    ny_btn_on: 'Включить новогоднее оформление',
    ny_btn_off: 'Выключить новогоднее оформление',
    theme_btn_light: 'Включить светлую тему',
    theme_btn_dark: 'Включить тёмную тему'
  }, D.txt || {});
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const finePointer = matchMedia('(hover: hover) and (pointer: fine)').matches;

  const toastEl = $('#toast');
  let toastTimer = null;
  function toast(text, ms = 3400) {
    if (!toastEl) return;
    toastEl.textContent = text;
    toastEl.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toastEl.classList.remove('show'), ms);
  }

  const head = $('#siteHead');
  const onScroll = () => head && head.classList.toggle('scrolled', scrollY > 12);
  addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  const burger = $('#burger');
  const mobileNav = $('#mobileNav');
  if (burger && mobileNav) {
    burger.addEventListener('click', () => {
      const open = mobileNav.classList.toggle('open');
      burger.classList.toggle('open', open);
      burger.setAttribute('aria-expanded', String(open));
    });
    $$('a', mobileNav).forEach(a => a.addEventListener('click', () => {
      mobileNav.classList.remove('open');
      burger.classList.remove('open');
      burger.setAttribute('aria-expanded', 'false');
    }));
  }

  const themeBtn = $('#themeToggle');
  if (themeBtn) {
    const root = document.documentElement;
    const isLight = () => root.getAttribute('data-theme') === 'light';
    const applyThemeBtn = () => {
      const t = isLight() ? TXT.theme_btn_dark : TXT.theme_btn_light;
      themeBtn.title = t;
      themeBtn.setAttribute('aria-label', t);
      themeBtn.setAttribute('aria-pressed', String(isLight()));
      const tc = $('#themeColor');
      if (tc) tc.setAttribute('content', isLight() ? '#f4f6fb' : '#08080f');
    };
    themeBtn.addEventListener('click', () => {
      const light = !isLight();
      root.setAttribute('data-theme', light ? 'light' : 'dark');
      try { localStorage.setItem('aura_theme', light ? 'light' : 'dark'); } catch (e) {}
      applyThemeBtn();
    });
    applyThemeBtn();
  }

  const revealEls = $$('.reveal');
  if ('IntersectionObserver' in window && !reduced) {
    const io = new IntersectionObserver(entries => {
      entries.forEach(en => {
        if (!en.isIntersecting) return;
        en.target.classList.add('in');
        setTimeout(() => en.target.classList.add('done'), 950);
        io.unobserve(en.target);
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
    revealEls.forEach(el => io.observe(el));
  } else {
    revealEls.forEach(el => el.classList.add('in', 'done'));
  }

  const counters = $$('[data-count]');
  const fmt = n => n.toLocaleString('ru-RU');
  function animateCount(el) {
    const target = parseInt(el.dataset.count, 10) || 0;
    if (reduced || target === 0) { el.textContent = fmt(target); return; }
    const t0 = performance.now(), dur = 950;
    const tick = now => {
      const p = Math.min(1, (now - t0) / dur);
      const e = 1 - Math.pow(1 - p, 3);
      el.textContent = fmt(Math.round(target * e));
      if (p < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  }
  if ('IntersectionObserver' in window) {
    const cio = new IntersectionObserver(entries => {
      entries.forEach(en => { if (en.isIntersecting) { animateCount(en.target); cio.unobserve(en.target); } });
    }, { threshold: 0.6 });
    counters.forEach(el => cio.observe(el));
  } else counters.forEach(animateCount);

  const heroVisual = $('.hero-visual');
  const hero = $('.hero');
  if (heroVisual && hero && finePointer && !reduced) {
    let raf = null;
    hero.addEventListener('mousemove', e => {
      if (raf) return;
      raf = requestAnimationFrame(() => {
        const r = hero.getBoundingClientRect();
        const mx = ((e.clientX - r.left) / r.width - 0.5) * 2;
        const my = ((e.clientY - r.top) / r.height - 0.5) * 2;
        heroVisual.style.setProperty('--mx', mx.toFixed(3));
        heroVisual.style.setProperty('--my', my.toFixed(3));
        raf = null;
      });
    });
    hero.addEventListener('mouseleave', () => {
      heroVisual.style.setProperty('--mx', 0);
      heroVisual.style.setProperty('--my', 0);
    });
  }

  if (finePointer && !reduced) {
    $$('.cards-grid .card, .works-grid .card').forEach(card => {
      if (card.closest('.cards-grid--scroll, .works-grid--scroll')) return;
      card.addEventListener('mousemove', e => {
        const r = card.getBoundingClientRect();
        const x = (e.clientX - r.left) / r.width - 0.5;
        const y = (e.clientY - r.top) / r.height - 0.5;
        card.style.transform =
          `perspective(950px) rotateX(${(-y * 5).toFixed(2)}deg) rotateY(${(x * 6).toFixed(2)}deg) translateY(-6px)`;
      });
      card.addEventListener('mouseleave', () => { card.style.transform = ''; });
    });
  }

  const chips = $$('.filters .chip');
  const cards = $$('.cards-grid .card');
  chips.forEach(chip => chip.addEventListener('click', () => {
    chips.forEach(c => c.classList.remove('active'));
    chip.classList.add('active');
    const f = chip.dataset.filter;
    cards.forEach(card => {
      const show = f === 'all' || card.dataset.category === f;
      card.classList.toggle('hide', !show);
      if (show) {
        card.classList.remove('pop');
        void card.offsetWidth;
        card.classList.add('pop');
      }
    });
    if (catGrid) { catGrid.scrollLeft = 0; catalogRefresh(); }
  }));

  function mouseDrag(sc, enabled) {
    if (!finePointer) return;
    let down = false, moved = false, sx = 0, sl = 0, pid = null;
    sc.addEventListener('pointerdown', e => {
      if (e.pointerType !== 'mouse' || e.button !== 0 || !enabled()) return;
      if (sc.scrollWidth <= sc.clientWidth + 2) return;
      down = true; moved = false; sx = e.clientX; sl = sc.scrollLeft; pid = e.pointerId;
    });
    sc.addEventListener('pointermove', e => {
      if (!down || e.pointerId !== pid) return;
      const dx = e.clientX - sx;
      if (!moved && Math.abs(dx) > 5) {
        moved = true;
        sc.classList.add('is-drag');
        try { sc.setPointerCapture(pid); } catch (err) {}
      }
      if (moved) { sc.scrollLeft = sl - dx; e.preventDefault(); }
    });
    const stop = e => {
      if (!down || e.pointerId !== pid) return;
      down = false;
      if (moved) { sc.classList.remove('is-drag'); try { sc.releasePointerCapture(pid); } catch (err) {} }
    };
    sc.addEventListener('pointerup', stop);
    sc.addEventListener('pointercancel', stop);
    sc.addEventListener('click', e => {
      if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; }
    }, true);
    sc.addEventListener('dragstart', e => e.preventDefault());
  }

  function safariScrollGuard(sc) {
    let sx = 0, sy = 0, sl = 0, axis = null;
    sc.addEventListener('touchstart', e => {
      if (e.touches.length !== 1) { axis = null; return; }
      sx = e.touches[0].clientX; sy = e.touches[0].clientY; sl = sc.scrollLeft; axis = null;
    }, { passive: true });
    sc.addEventListener('touchmove', e => {
      if (e.touches.length !== 1 || axis === 'y') return;
      const dx = e.touches[0].clientX - sx, dy = e.touches[0].clientY - sy;
      if (axis === null) {
        if (Math.abs(dx) < 7 && Math.abs(dy) < 7) return;
        axis = Math.abs(dx) > Math.abs(dy) ? 'x' : 'y';
        if (axis === 'y') return;
      }
      const max = sc.scrollWidth - sc.clientWidth;
      const next = sl - dx;
      const atEdge = (next <= 0 && sc.scrollLeft <= 0) || (next >= max && sc.scrollLeft >= max - 1);
      if (atEdge && e.cancelable) e.preventDefault();
    }, { passive: false });
  }

  const catGrid = $('#cardsGrid'), catPrev = $('#catPrev'), catNext = $('#catNext');
  const catVisible = () => cards.filter(c => !c.classList.contains('hide'));
  function catalogRefresh() {
    if (!catGrid || !catPrev || !catNext) return;
    const max = catGrid.scrollWidth - catGrid.clientWidth;
    catPrev.disabled = catGrid.scrollLeft <= 4;
    catNext.disabled = catGrid.scrollLeft >= max - 4;
    catPrev.parentElement.classList.toggle('is-idle', max <= 4);
  }
  if (catGrid && catPrev && catNext) {
    const catGo = dir => {
      const vis = catVisible();
      if (!vis.length) return;
      const step = vis.length > 1 ? vis[1].offsetLeft - vis[0].offsetLeft : vis[0].offsetWidth + 14;
      const i = Math.max(0, Math.min(vis.length - 1, Math.round(catGrid.scrollLeft / step) + dir));
      const card = vis[i];
      const target = matchMedia('(max-width:680px)').matches
        ? Math.max(0, catGrid.scrollLeft + card.getBoundingClientRect().left - catGrid.getBoundingClientRect().left - (catGrid.clientWidth - card.offsetWidth) / 2)
        : Math.max(0, card.offsetLeft - vis[0].offsetLeft);
      try { catGrid.scrollTo({ left: target, behavior: 'smooth' }); } catch (err) { catGrid.scrollLeft = target; }
      setTimeout(() => { if (Math.abs(catGrid.scrollLeft - target) > 6) catGrid.scrollLeft = target; }, 450);
    };
    catPrev.addEventListener('click', () => catGo(-1));
    catNext.addEventListener('click', () => catGo(1));
    catGrid.addEventListener('scroll', catalogRefresh, { passive: true });
    window.addEventListener('resize', catalogRefresh);
    catalogRefresh();
    mouseDrag(catGrid, () => catGrid.classList.contains('cards-grid--scroll') && matchMedia('(min-width:681px)').matches);
    safariScrollGuard(catGrid);
  }

  $$('.faq-item').forEach(item => {
    const q = $('.faq-q', item);
    const a = $('.faq-a', item);
    q.addEventListener('click', () => {
      const isOpen = item.classList.contains('open');
      $$('.faq-item.open').forEach(o => {
        o.classList.remove('open');
        $('.faq-a', o).style.maxHeight = '0px';
        $('.faq-q', o).setAttribute('aria-expanded', 'false');
      });
      if (!isOpen) {
        item.classList.add('open');
        a.style.maxHeight = a.scrollHeight + 'px';
        q.setAttribute('aria-expanded', 'true');
      }
    });
  });

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext !== false) {
      return navigator.clipboard.writeText(text).then(() => true).catch(() => legacyCopy(text));
    }
    return Promise.resolve(legacyCopy(text));
  }
  function legacyCopy(text) {
    try {
      const ta = document.createElement('textarea');
      ta.value = text;
      ta.style.cssText = 'position:fixed;opacity:0;left:-999px';
      document.body.appendChild(ta);
      ta.select();
      const ok = document.execCommand('copy');
      ta.remove();
      return ok;
    } catch { return false; }
  }

  function buy(productId) {
    if (!D.salesOpen) {
      toast('⏸ ' + D.pauseMsg + ' ' + TXT.toast_pause_cat);
      return;
    }
    let msg;
    if (productId === 'custom') {
      msg = TXT.msg_custom;
    } else {
      const p = D.products.find(x => String(x.id) === String(productId));
      if (!p) return;
      msg = TXT.msg_buy
        .replaceAll('{title}', p.title)
        .replaceAll('{price}', p.priceFmt)
        .replaceAll('{site}', D.siteUrl || location.host);
    }
    window.open(D.vk, '_blank', 'noopener');
    copyText(msg).then(ok => toast(ok ? TXT.toast_copied : TXT.toast_nocopy));
  }

  document.addEventListener('click', e => {
    const paused = e.target.closest('[data-buy-paused]');
    if (paused) {
      e.preventDefault();
      paused.classList.remove('shake');
      void paused.offsetWidth;
      paused.classList.add('shake');
      toast('⏸ ' + D.pauseMsg + ' ' + TXT.toast_pause_btn);
      return;
    }
    const btn = e.target.closest('[data-buy]');
    if (btn) {
      e.preventDefault();
      buy(btn.dataset.buy);
    }
  });

  $$('.cards-grid .card[data-href]').forEach(card => {
    card.addEventListener('click', e => {
      if (e.target.closest('a, button')) return;
      location.href = card.dataset.href;
    });
  });

  const workModal = $('#workModal');
  if (workModal && Array.isArray(D.works)) {
    const wImg = $('#workModalImg'), wThumbs = $('#workModalThumbs'),
          wTag = $('#workModalTag'), wTitle = $('#workModalTitle'),
          wDesc = $('#workModalDesc'), wLink = $('#workModalLink'), wDead = $('#workModalDead'),
          wmPrev = $('#wmPrev'), wmNext = $('#wmNext'),
          wmCount = $('#wmCount'), wmZoom = $('#wmZoom');
    const lb = $('#workLightbox');
    const lbImg = lb ? $('#workLightboxImg') : null,
          lbPrev = lb ? $('#workLightboxPrev') : null,
          lbNext = lb ? $('#workLightboxNext') : null,
          lbCount = lb ? $('#workLightboxCount') : null,
          lbTitle = lb ? $('#workLightboxTitle') : null,
          lbThumbs = lb ? $('#workLightboxThumbs') : null,
          lbStage = lb ? $('#workLightboxStage') : null;
    let lastFocus = null, curImgs = [], curIdx = 0, swipedAt = 0, lbTouch = null;

    /* плавная смена фотографии в попапе */
    function setMainPhoto(src, animate) {
      if (!animate) { wImg.src = src; wImg.style.opacity = '1'; return; }
      wImg.style.opacity = '0';
      setTimeout(() => {
        wImg.src = src;
        wImg.onload = () => { wImg.style.opacity = '1'; };
      }, 120);
    }

    /* стрелки, счётчик, активные миниатюры — и в попапе, и в лайтбоксе */
    function syncChrome() {
      const many = curImgs.length > 1;
      if (wmCount) { wmCount.hidden = !many; wmCount.textContent = many ? (curIdx + 1) + ' / ' + curImgs.length : ''; }
      if (wmPrev) wmPrev.hidden = !many;
      if (wmNext) wmNext.hidden = !many;
      $$('.work-modal-thumb', wThumbs).forEach((x, k) => x.classList.toggle('active', k === curIdx));
      if (lb && !lb.hidden) {
        if (lbCount) { lbCount.hidden = !many; lbCount.textContent = many ? (curIdx + 1) + ' / ' + curImgs.length : ''; }
        if (lbPrev) lbPrev.hidden = !many;
        if (lbNext) lbNext.hidden = !many;
        $$('.work-lb-thumb', lbThumbs).forEach((x, k) => x.classList.toggle('active', k === curIdx));
      }
    }

    /* показать фото №i (с зацикливанием) в попапе и, если открыт, в лайтбоксе */
    function showWorkPhoto(i, animate) {
      if (!curImgs.length) return;
      curIdx = ((i % curImgs.length) + curImgs.length) % curImgs.length;
      setMainPhoto(curImgs[curIdx], animate !== false);
      if (lb && !lb.hidden && lbImg) {
        lbImg.style.opacity = '0';
        const pre = new Image();
        pre.onload = () => { lbImg.src = pre.src; lbImg.style.opacity = '1'; };
        pre.src = curImgs[curIdx];
        lbImg.alt = (wTitle.textContent || '') + ' — фото ' + (curIdx + 1) + ' из ' + curImgs.length;
      }
      syncChrome();
    }

    function openWork(id) {
      const w = D.works.find(x => String(x.id) === String(id));
      if (!w) return;
      wTag.textContent = w.tag || 'Портфолио';
      wTitle.textContent = w.title;
      wDesc.textContent = w.desc || '';
      wDesc.hidden = !w.desc;
      if (w.url) { wLink.href = w.url; wLink.hidden = false; wDead.hidden = true; }
      else { wLink.hidden = true; wDead.hidden = false; }
      curImgs = (Array.isArray(w.imgs) ? w.imgs : []).slice();
      curIdx = 0;
      wImg.style.opacity = curImgs.length ? '1' : '0';
      wImg.src = curImgs[0] || '';
      wImg.alt = w.title;

      /* миниатюры в попапе */
      wThumbs.innerHTML = '';
      wThumbs.hidden = curImgs.length < 2;
      curImgs.forEach((src, k) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'work-modal-thumb' + (k === 0 ? ' active' : '');
        b.setAttribute('aria-label', 'Фото ' + (k + 1));
        const im = document.createElement('img');
        im.src = src; im.alt = ''; im.loading = 'lazy';
        b.appendChild(im);
        b.addEventListener('click', () => showWorkPhoto(k));
        wThumbs.appendChild(b);
      });
      syncChrome();

      lastFocus = document.activeElement;
      workModal.hidden = false;
      document.body.classList.add('modal-open');
      const x = $('.work-modal-x', workModal);
      if (x) x.focus();
    }

    function closeWork() {
      workModal.hidden = true;
      document.body.classList.remove('modal-open');
      if (lastFocus && lastFocus.focus) lastFocus.focus();
    }

    /* ---------- полноэкранный просмотр: как на странице шаблона ---------- */
    function openLightbox() {
      if (!lb || !curImgs.length) return;
      if (lbTitle) lbTitle.textContent = wTitle.textContent || '';
      if (lbThumbs) {
        lbThumbs.innerHTML = '';
        curImgs.forEach((src, k) => {
          const b = document.createElement('button');
          b.type = 'button';
          b.className = 'work-lb-thumb' + (k === curIdx ? ' active' : '');
          b.dataset.i = k;
          b.setAttribute('aria-label', 'Фото ' + (k + 1));
          const im = document.createElement('img');
          im.src = src; im.alt = ''; im.loading = 'lazy';
          b.appendChild(im);
          lbThumbs.appendChild(b);
        });
        lbThumbs.hidden = curImgs.length < 2;
      }
      lbImg.src = curImgs[curIdx] || '';
      lbImg.alt = (wTitle.textContent || '') + ' — фото ' + (curIdx + 1) + ' из ' + curImgs.length;
      lb.hidden = false;
      document.body.classList.add('lightbox-open');
      syncChrome();
      const x = lb.querySelector('.work-lightbox-x');
      if (x) x.focus({ preventScroll: true });
    }

    function closeLightbox() {
      if (!lb || lb.hidden) return;
      lb.hidden = true;
      document.body.classList.remove('lightbox-open');
      if (wmZoom && wmZoom.focus) wmZoom.focus({ preventScroll: true });
    }

    /* листание внутри попапа */
    if (wmPrev) wmPrev.addEventListener('click', () => showWorkPhoto(curIdx - 1));
    if (wmNext) wmNext.addEventListener('click', () => showWorkPhoto(curIdx + 1));
    if (wmZoom) wmZoom.addEventListener('click', openLightbox);
    if (wImg) wImg.addEventListener('click', openLightbox);

    document.addEventListener('click', e => {
      const opener = e.target.closest('[data-work-open]');
      if (opener) { e.preventDefault(); openWork(opener.dataset.workOpen); return; }
      if (e.target.closest('[data-work-close]')) { closeWork(); return; }
      const card = e.target.closest('.works-grid .card[data-work]');
      if (card && !e.target.closest('a, button')) openWork(card.dataset.work);
    });

    if (lb) {
      lb.addEventListener('click', e => {
        if (e.target.closest('[data-lb-close]')) { closeLightbox(); return; }
        if (Date.now() - swipedAt < 350) return;              // не закрываем сразу после свайпа
        if (e.target === lbImg) return;                        // клик по самому фото не закрывает
        if (e.target.closest('.work-lightbox-arrow, .work-lightbox-panel')) return;
        closeLightbox();
      });
      if (lbPrev) lbPrev.addEventListener('click', () => showWorkPhoto(curIdx - 1));
      if (lbNext) lbNext.addEventListener('click', () => showWorkPhoto(curIdx + 1));
      if (lbThumbs) {
        lbThumbs.addEventListener('click', e => {
          const b = e.target.closest('.work-lb-thumb');
          if (b) showWorkPhoto(parseInt(b.dataset.i, 10) || 0);
        });
      }
      if (lbStage) {
        lbStage.addEventListener('pointerdown', e => {
          lbTouch = { x: e.clientX, y: e.clientY, id: e.pointerId };
        });
        lbStage.addEventListener('pointerup', e => {
          if (!lbTouch || e.pointerId !== lbTouch.id) return;
          const dx = e.clientX - lbTouch.x, dy = e.clientY - lbTouch.y;
          lbTouch = null;
          if (Math.abs(dx) > 44 && Math.abs(dx) > Math.abs(dy)) {
            showWorkPhoto(curIdx + (dx < 0 ? 1 : -1));
            swipedAt = Date.now();
          }
        });
        lbStage.addEventListener('pointercancel', () => { lbTouch = null; });
      }
    }

    $$('.works-grid .card[data-work]').forEach(card => {
      card.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openWork(card.dataset.work); }
      });
    });

    document.addEventListener('keydown', e => {
      if (lb && !lb.hidden) {
        if (e.key === 'Escape') { e.preventDefault(); closeLightbox(); }
        else if (e.key === 'ArrowLeft') { e.preventDefault(); showWorkPhoto(curIdx - 1); }
        else if (e.key === 'ArrowRight') { e.preventDefault(); showWorkPhoto(curIdx + 1); }
        return;
      }
      if (e.key === 'Escape' && !workModal.hidden) closeWork();
    });
  }

  const year = $('#year');
  if (year) year.textContent = new Date().getFullYear();

  const nyToggle = $('#nyToggle');
  if (D.ny && nyToggle) {
    const snowCv = $('#nySnow');
    const garland = $('#nyGarland');
    const nyOn = () => document.body.classList.contains('ny');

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
      flakes = Array.from({ length: Math.min(130, Math.round(W / 11)) }, () => newFlake(true));
    }
    function drawStar(f) {
      ctx.strokeStyle = document.documentElement.getAttribute('data-theme') === 'light' ? '#7fb0d8' : '#dff0ff'; ctx.lineWidth = 1;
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
      const snowFill = document.documentElement.getAttribute('data-theme') === 'light' ? '#9cc2e2' : '#eaf6ff';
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
      nyToggle.setAttribute('aria-pressed', String(nyOn()));
      nyToggle.title = nyOn() ? TXT.ny_btn_off : TXT.ny_btn_on;
    }
    nyToggle.addEventListener('click', () => {
      const on = document.body.classList.toggle('ny');
      try { localStorage.setItem('aura_ny', on ? '1' : '0'); } catch (e) {}
      applyBtn();
      if (on) { buildGarland(); startSnow(); toast(TXT.ny_toast_on); }
      else { stopSnow(); toast(TXT.ny_toast_off); }
    });

    let rsz = null;
    addEventListener('resize', () => {
      clearTimeout(rsz);
      rsz = setTimeout(() => { buildGarland(); if (ctx) sizeSnow(); }, 180);
    }, { passive: true });
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) stopSnow();
      else if (nyOn()) startSnow();
    });

    applyBtn();
    buildGarland();
    if (nyOn()) startSnow();
  }
  const wGrid = $('.works-grid'), wPrev = $('#worksPrev'), wNext = $('#worksNext');
  if (wGrid && wPrev && wNext) {
    const wCards = () => $$('.card', wGrid);
    const wGo = dir => {
      const cards = wCards();
      if (!cards.length) return;
      const step = cards.length > 1 ? cards[1].offsetLeft - cards[0].offsetLeft : cards[0].offsetWidth + 14;
      const i = Math.max(0, Math.min(cards.length - 1, Math.round(wGrid.scrollLeft / step) + dir));
      const card = cards[i];
      const target = matchMedia('(max-width:680px)').matches
        ? Math.max(0, wGrid.scrollLeft + card.getBoundingClientRect().left - wGrid.getBoundingClientRect().left - (wGrid.clientWidth - card.offsetWidth) / 2)
        : Math.max(0, card.offsetLeft - cards[0].offsetLeft);
      try { wGrid.scrollTo({ left: target, behavior: 'smooth' }); } catch (err) { wGrid.scrollLeft = target; }
      setTimeout(() => { if (Math.abs(wGrid.scrollLeft - target) > 6) wGrid.scrollLeft = target; }, 450);
    };
    const wUpd = () => {
      const max = wGrid.scrollWidth - wGrid.clientWidth;
      wPrev.disabled = wGrid.scrollLeft <= 4;
      wNext.disabled = wGrid.scrollLeft >= max - 4;
      wPrev.parentElement.classList.toggle('is-idle', max <= 4);
    };
    wPrev.addEventListener('click', () => wGo(-1));
    wNext.addEventListener('click', () => wGo(1));
    wGrid.addEventListener('scroll', wUpd, { passive: true });
    window.addEventListener('resize', wUpd);
    wUpd();
    mouseDrag(wGrid, () => wGrid.classList.contains('works-grid--scroll') && matchMedia('(min-width:681px)').matches);
    safariScrollGuard(wGrid);
  }

})();

(() => {
  const f = document.getElementById('leadForm');
  if (!f) return;
  const msg = document.getElementById('leadMsg');
  const done = document.getElementById('leadDone');
  const el = f.elements;
  f.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    msg.textContent = ''; msg.classList.remove('err');
    const fail = (t) => { msg.textContent = t; msg.classList.add('err'); };
    if (el.name.value.trim().length < 2) return fail('Напишите, как к вам обращаться.');
    if (el.contact.value.trim().length < 3) return fail('Оставьте телефон, @telegram или ссылку VK — иначе мы не сможем ответить.');
    const btn = f.querySelector('button[type=submit]');
    btn.disabled = true; const label = btn.textContent; btn.textContent = 'Отправляем…';
    try {
      const fd = new FormData(f);
      let r;
      try {
        r = await fetch('/lead.php', { method: 'POST', body: fd });
        if (r.redirected || r.status === 404 || r.status === 405) r = await fetch('/lead', { method: 'POST', body: fd });
      } catch (err) {
        r = await fetch('/lead', { method: 'POST', body: fd });
      }
      const j = await r.json();
      if (j.ok) { f.hidden = true; done.hidden = false; }
      else fail(j.error || 'Не получилось отправить. Попробуйте ещё раз или напишите нам в VK.');
    } catch (e) {
      fail('Ошибка сети. Попробуйте ещё раз или напишите нам в VK/Telegram.');
    }
    btn.disabled = false; btn.textContent = label;
  });

})();
