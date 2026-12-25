/* AURA sites — админка: превью картинки, живой расчёт скидки, подтверждения */
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);

  /* flash-сообщение само исчезает */
  const flash = $('#flash');
  if (flash) setTimeout(() => { flash.classList.add('fade'); setTimeout(() => flash.remove(), 600); }, 4200);

  /* подтверждение удаления */
  document.querySelectorAll('form[data-confirm]').forEach(f => {
    f.addEventListener('submit', e => {
      if (!confirm(f.dataset.confirm)) e.preventDefault();
    });
  });

  /* превью загружаемой картинки */
  const fileInput = $('#imageFile');
  const preview = $('#imgPreview');
  if (fileInput && preview) {
    fileInput.addEventListener('change', () => {
      const f = fileInput.files && fileInput.files[0];
      if (!f || !f.type.startsWith('image/')) return;
      const url = URL.createObjectURL(f);
      let img = $('#imgPreviewImg');
      if (!img) {
        preview.replaceChildren();
        img = document.createElement('img');
        img.id = 'imgPreviewImg';
        preview.appendChild(img);
      }
      img.src = url;
    });
  }

  /* живой расчёт скидки */
  const price = $('#priceInput');
  const oldPrice = $('#oldPriceInput');
  const pctOut = $('#pctPreview');
  function calcPct() {
    if (!price || !oldPrice || !pctOut) return;
    const p = parseInt(price.value, 10);
    const o = parseInt(oldPrice.value, 10);
    if (p > 0 && o > p) {
      const pct = Math.round((1 - p / o) * 100);
      pctOut.textContent = `Скидка −${pct}% — на витрине будет зачёркнутая цена`;
    } else if (o > 0 && o <= p) {
      pctOut.textContent = 'Старая цена не выше текущей — скидки не будет';
    } else {
      pctOut.textContent = '';
    }
  }
  if (price && oldPrice) {
    price.addEventListener('input', calcPct);
    oldPrice.addEventListener('input', calcPct);
    calcPct();
  }

  /* ---------- категория/бейдж: «Свой вариант…» ---------- */
  document.querySelectorAll('.js-custom-select').forEach(sel => {
    const input = document.getElementById(sel.dataset.custom);
    if (!input) return;
    const sync = () => {
      const custom = sel.value === '__custom__';
      input.classList.toggle('hidden', !custom);
      if (custom) input.focus();
    };
    sel.addEventListener('change', sync);
  });

  /* ---------- чип-редактор списков (категории, бейджи) ---------- */
  document.querySelectorAll('.chip-editor').forEach(ed => {
    const hidden = document.getElementById(ed.dataset.input);
    if (!hidden) return;
    const max = parseInt(ed.dataset.max, 10) || 64;
    let items = [];
    try { items = JSON.parse(hidden.value) || []; } catch (e) { items = []; }

    const list = document.createElement('div');
    list.className = 'chip-list';
    const addRow = document.createElement('div');
    addRow.className = 'chip-add';
    const inp = document.createElement('input');
    inp.type = 'text';
    inp.maxLength = max;
    inp.placeholder = ed.dataset.placeholder || 'Добавить…';
    const addBtn = document.createElement('button');
    addBtn.type = 'button';
    addBtn.className = 'btn btn-ghost btn-sm';
    addBtn.textContent = '+ Добавить';
    addRow.append(inp, addBtn);
    ed.append(list, addRow);

    const sync = () => { hidden.value = JSON.stringify(items); };
    const render = () => {
      list.replaceChildren();
      items.forEach((v, i) => {
        const chip = document.createElement('span');
        chip.className = 'ed-chip';
        chip.append(v);
        const x = document.createElement('button');
        x.type = 'button';
        x.title = 'Убрать «' + v + '»';
        x.textContent = '×';
        x.addEventListener('click', () => { items.splice(i, 1); sync(); render(); });
        chip.appendChild(x);
        list.appendChild(chip);
      });
      if (!items.length) {
        const em = document.createElement('span');
        em.className = 'muted';
        em.style.fontSize = '13px';
        em.textContent = 'Список пуст — добавьте первый вариант';
        list.appendChild(em);
      }
    };
    const add = () => {
      const v = inp.value.trim().slice(0, max);
      if (!v) return;
      if (!items.includes(v) && items.length < 40) { items.push(v); sync(); render(); }
      inp.value = '';
      inp.focus();
    };
    addBtn.addEventListener('click', add);
    inp.addEventListener('keydown', e => {
      if (e.key === 'Enter') { e.preventDefault(); add(); }
    });
    render();
    sync();
  });

  /* ---------- порядок блоков главной: drag-and-drop + стрелки ---------- */
  document.querySelectorAll('.block-sorter').forEach(sorter => {
    const hidden = document.getElementById(sorter.dataset.input);
    const list = sorter.querySelector('.bs-list');
    if (!hidden || !list) return;
    const rows = () => [...list.querySelectorAll('.bs-row')];
    const sync = () => {
      const r = rows();
      hidden.value = JSON.stringify(r.map(x => x.dataset.block));
      r.forEach((x, i) => {
        x.querySelector('.bs-num').textContent = i + 1;
        x.querySelector('.bs-up').disabled = i === 0;
        x.querySelector('.bs-down').disabled = i === r.length - 1;
      });
    };
    let dragEl = null;
    rows().forEach(row => {
      row.addEventListener('dragstart', e => {
        dragEl = row;
        row.classList.add('drag');
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', row.dataset.block); } catch (err) {}
      });
      row.addEventListener('dragend', () => { row.classList.remove('drag'); dragEl = null; sync(); });
      row.addEventListener('dragover', e => {
        e.preventDefault();
        if (!dragEl || dragEl === row) return;
        const r = row.getBoundingClientRect();
        const before = (e.clientY - r.top) < r.height / 2;
        list.insertBefore(dragEl, before ? row : row.nextSibling);
      });
      row.querySelector('.bs-up').addEventListener('click', () => {
        const prev = row.previousElementSibling;
        if (prev) list.insertBefore(row, prev);
        sync();
        row.querySelector('.bs-up').focus();
      });
      row.querySelector('.bs-down').addEventListener('click', () => {
        const next = row.nextElementSibling;
        if (next) list.insertBefore(next, row);
        sync();
        row.querySelector('.bs-down').focus();
      });
    });
    list.addEventListener('dragover', e => e.preventDefault());
    list.addEventListener('drop', e => { e.preventDefault(); sync(); });
    sync();
  });

  /* ---------- тексты сайта: сброс поля и поиск ---------- */
  document.querySelectorAll('.txt-reset').forEach(btn => {
    btn.addEventListener('click', () => {
      const field = btn.closest('.txt-field').querySelector('input,textarea');
      if (!field) return;
      field.value = btn.dataset.default;
      field.classList.remove('txt-restored');
      void field.offsetWidth;
      field.classList.add('txt-restored');
      field.focus();
    });
  });
  const txtSearch = $('#textsSearch');
  if (txtSearch) {
    txtSearch.addEventListener('input', () => {
      const q = txtSearch.value.trim().toLowerCase();
      document.querySelectorAll('.txt-group').forEach(group => {
        let shown = 0;
        group.querySelectorAll('.txt-field').forEach(f => {
          const hit = !q || (f.dataset.search || '').includes(q);
          f.classList.toggle('hidden', !hit);
          if (hit) shown++;
        });
        group.classList.toggle('hidden', q && !shown);
        if (q && shown) group.open = true;
      });
    });
  }
})();

/* ---------- заказ: селект статуса перекрашивается на лету ---------- */
(() => {
  const sel = document.getElementById('statusSelect');
  if (!sel) return;
  sel.addEventListener('change', () => {
    sel.className = 'st-select st-' + sel.value;
  });
})();


/* ---------- мобильное меню админки ---------- */
(() => {
  const burger = document.getElementById('admBurger');
  const side = document.querySelector('.adm-side');
  const backdrop = document.getElementById('admBackdrop');
  if (!burger || !side) return;
  const setOpen = (open) => {
    side.classList.toggle('open', open);
    burger.classList.toggle('open', open);
    burger.setAttribute('aria-expanded', String(open));
    if (backdrop) backdrop.classList.toggle('show', open);
    document.body.classList.toggle('adm-lock', open);
  };
  burger.addEventListener('click', () => setOpen(!side.classList.contains('open')));
  if (backdrop) backdrop.addEventListener('click', () => setOpen(false));
  side.querySelectorAll('a').forEach(a => a.addEventListener('click', () => setOpen(false)));
  document.addEventListener('keydown', e => { if (e.key === 'Escape') setOpen(false); });
  const mq = matchMedia('(min-width:821px)');
  const onMq = e => { if (e.matches) setOpen(false); };
  if (mq.addEventListener) mq.addEventListener('change', onMq);
  /* Таблицы на телефоне: оборачиваем в блок с горизонтальной прокруткой,
     чтобы они не вылезали за границы панели. */
  document.querySelectorAll('table.tbl').forEach(t => {
    if (t.parentElement.classList.contains('tbl-scroll')) return;
    const w = document.createElement('div');
    w.className = 'tbl-scroll';
    t.parentNode.insertBefore(w, t);
    w.appendChild(t);
  });
})();

/* ---------- сворачиваемая группа «Свёрнутые разделы» в меню админки ---------- */
(() => {
  const fold = document.getElementById('admNavFold');
  if (!fold) return;
  const btn = fold.querySelector('.adm-nav-fold-btn');
  const list = fold.querySelector('.adm-nav-fold-list');
  if (!btn || !list) return;
  const setOpen = (open) => {
    fold.classList.toggle('open', open);
    btn.setAttribute('aria-expanded', String(open));
  };
  btn.addEventListener('click', () => setOpen(!fold.classList.contains('open')));
  /* Если открыт раздел из свёрнутой группы — раскрываем её сразу */
  if (list.querySelector('a.active')) setOpen(true);
})();

/* ---------- пункт «VK-бот» в меню: гарантированно, при любой версии разметки ---------- */
(() => {
  const nav = document.querySelector('.adm-nav');
  if (!nav || nav.querySelector('a[href="/admin/vkbot"], a[href="/admin/vkbot.php"]')) return;
  const a = document.createElement('a');
  a.href = '/admin/vkbot';
  a.innerHTML = '<i>\u2706</i> VK-\u0431\u043e\u0442';
  if (/\/admin\/vkbot(\.php)?/.test(location.pathname)) a.className = 'active';
  const settings = nav.querySelector('a[href="/admin/settings"], a[href="/admin/settings.php"]');
  if (settings && settings.parentElement === nav) nav.insertBefore(a, settings);
  else nav.appendChild(a);
})();
