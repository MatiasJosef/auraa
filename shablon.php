<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/layout.php';

try {
    $v = aura_boot();
} catch (Throwable $ex) {
    error_log('[aura-shablon] ' . $ex->getMessage());
    http_response_code(503);
    exit('<!DOCTYPE html><meta charset="utf-8"><title>Технические работы</title><body style="background:#0a0a12;color:#f2f2f8;font:16px/1.6 system-ui;display:grid;place-items:center;min-height:100vh"><div style="text-align:center"><h1>✦ Технические работы</h1><p>Сайт скоро вернётся.</p></div>');
}

$slug = (string)($_GET['slug'] ?? '');
$p = find_product_by_slug($slug);

if (!$p) {
    http_response_code(404);
    aura_top($v, [
        'title' => 'Шаблон не найден | ' . $v['brand'],
        'desc'  => 'Такого шаблона нет в каталоге — посмотрите другие готовые сайты.',
        'path'  => '/demos/',
        'noindex' => true,
    ]);
    ?>
    <section class="dm-page">
        <div class="wrap">
            <div class="empty reveal" style="padding:90px 0">
                <span>✦</span>
                <p>Такой шаблон не найден — возможно, он снят с витрины.</p>
                <a class="btn btn-primary btn-lg" href="/demos/" style="margin-top:22px">Смотреть готовые сайты</a>
            </div>
        </div>
    </section>
    <?php
    aura_connect($v);
    aura_bottom($v);
    exit;
}

$pct   = discount_pct($p);
$imgs  = array_map('image_url', product_gallery($p));
$main  = $imgs[0] ?? image_url('');
$href  = product_url($p);
$paras = preg_split('/\n\s*\n/', trim((string)($p['details'] ?? '') !== '' ? (string)$p['details'] : (string)$p['description'])) ?: [];
$feats = array_values(array_filter(array_map('trim', explode("\n", (string)$p['features']))));
$others = array_values(array_filter($v['products'], fn($x) => (int)$x['id'] !== (int)$p['id']));
$others = array_slice($others, 0, 3);
$imgsJson = json_encode($imgs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$multi = count($imgs) > 1;

aura_top($v, [
    'title' => $p['title'] . ' — готовый сайт купить | ' . $v['brand'],
    'desc'  => $p['short_desc'] !== '' ? $p['short_desc'] : ('Готовый сайт «' . $p['title'] . '»: живое демо, цена ' . money((int)$p['price']) . ', адаптация под ваш бренд за 1–3 дня.'),
    'path'  => $href,
    'ogimg' => strpos($main, 'http') === 0 ? $main : ($v['siteUrl'] . '/' . ltrim($main, '/')),
]);
?>
<style>
/* --- Полноэкранный просмотр фото шаблона --- */
.sh-main-btn{display:block;width:100%;padding:0;border:0;background:none;cursor:zoom-in;line-height:0;position:relative;font:inherit;color:inherit;border-radius:inherit}
.sh-main-btn:focus-visible{outline:2px solid var(--v);outline-offset:3px}
.sh-main-btn img{pointer-events:none}
.sh-zoom-hint{position:absolute;left:14px;bottom:14px;display:inline-flex;align-items:center;gap:7px;padding:7px 12px;border-radius:999px;background:rgba(8,8,15,.66);border:1px solid rgba(255,255,255,.18);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);color:#fff;font-size:12px;font-weight:600;line-height:1;opacity:0;transform:translateY(6px);transition:opacity .2s,transform .2s;pointer-events:none}
.sh-main-btn:hover .sh-zoom-hint,.sh-main-btn:focus-visible .sh-zoom-hint{opacity:1;transform:none}
@media (hover:none){.sh-zoom-hint{opacity:1;transform:none}}
.sh-lb{position:fixed;inset:0;z-index:400;display:grid;grid-template-rows:minmax(0,1fr) auto;align-items:center;justify-items:center;gap:14px;padding:56px 76px 18px;background:rgba(4,4,10,.94);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);animation:shLbFade .18s ease;cursor:zoom-out;overscroll-behavior:contain}
.sh-lb[hidden]{display:none}
@keyframes shLbFade{from{opacity:0}to{opacity:1}}
.sh-lb-stage{display:flex;align-items:center;justify-content:center;min-width:0;min-height:0;width:100%;height:100%;cursor:default;touch-action:pan-y}
.sh-lb-stage img{max-width:100%;max-height:calc(100vh - 170px);max-height:calc(100dvh - 170px);width:auto;height:auto;border-radius:12px;box-shadow:0 30px 100px -30px #000;user-select:none;-webkit-user-select:none;-webkit-user-drag:none;background:#0b0b14;opacity:1;transition:opacity .16s}
.sh-lb-count{position:absolute;top:16px;left:50%;transform:translateX(-50%);padding:6px 14px;border-radius:999px;background:rgba(12,12,22,.72);border:1px solid rgba(255,255,255,.14);color:#e9e9f4;font-size:12.5px;font-weight:600;letter-spacing:.04em;pointer-events:none}
.sh-lb-x{position:absolute;top:12px;right:12px;width:46px;height:46px;border-radius:50%;border:1px solid rgba(255,255,255,.16);background:rgba(14,14,24,.72);color:#fff;font-size:26px;line-height:1;display:grid;place-items:center;cursor:pointer;transition:transform .2s,background .2s}
.sh-lb-x:hover{background:rgba(139,92,246,.35);transform:rotate(90deg)}
.sh-lb-nav{position:absolute;top:50%;transform:translateY(-50%);width:52px;height:52px;border-radius:50%;border:1px solid rgba(255,255,255,.16);background:rgba(14,14,24,.72);color:#fff;font-size:30px;line-height:1;display:grid;place-items:center;cursor:pointer;transition:background .2s,transform .2s}
.sh-lb-nav:hover{background:rgba(139,92,246,.4);transform:translateY(-50%) scale(1.06)}
.sh-lb-prev{left:12px}
.sh-lb-next{right:12px}
.sh-lb-thumbs{display:flex;gap:8px;max-width:100%;overflow-x:auto;padding:2px;cursor:default;scrollbar-width:none}
.sh-lb-thumbs::-webkit-scrollbar{display:none}
.sh-lb-thumb{flex:0 0 auto;width:74px;height:50px;padding:0;border-radius:9px;overflow:hidden;border:2px solid transparent;background:rgba(255,255,255,.06);cursor:pointer;opacity:.55;transition:opacity .2s,border-color .2s}
.sh-lb-thumb img{width:100%;height:100%;object-fit:cover;display:block}
.sh-lb-thumb:hover{opacity:.85}
.sh-lb-thumb.active{border-color:var(--v);opacity:1}
@media (max-width:760px){
  .sh-lb{padding:52px 10px 14px;gap:10px}
  .sh-lb-nav{width:42px;height:42px;font-size:24px}
  .sh-lb-prev{left:6px}
  .sh-lb-next{right:6px}
  .sh-lb-x{top:6px;right:6px;width:40px;height:40px;font-size:23px}
  .sh-lb-count{top:10px}
  .sh-lb-thumb{width:58px;height:40px}
  .sh-lb-stage img{max-height:calc(100vh - 150px);max-height:calc(100dvh - 150px)}
}
@media (prefers-reduced-motion:reduce){.sh-lb{animation:none}}
</style>
<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org', '@type' => 'Product',
    'name' => $p['title'], 'image' => $imgs,
    'description' => $p['short_desc'] !== '' ? $p['short_desc'] : mb_substr(strip_tags((string)$p['description']), 0, 300),
    'brand' => ['@type' => 'Brand', 'name' => $v['brand']],
    'offers' => ['@type' => 'Offer', 'url' => $v['siteUrl'] . $href, 'priceCurrency' => 'RUB', 'price' => (int)$p['price'],
        'availability' => $v['salesOpen'] ? 'https://schema.org/InStock' : 'https://schema.org/PreOrder'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>

<section class="sh-page">
    <div class="wrap">
        <nav class="crumbs reveal" aria-label="Хлебные крошки">
            <a href="/">Главная</a><span>✦</span><a href="/demos/">Готовые сайты</a><span>✦</span><b><?= e($p['title']) ?></b>
        </nav>

        <div class="sh-grid">
            <div class="sh-left">
                <div class="sh-gallery reveal">
                    <div class="sh-main">
                        <?php if ($imgs): ?><button type="button" class="sh-main-btn" id="shZoomBtn" aria-label="Открыть фото в полном размере"><img id="shMainImg" src="<?= e($main) ?>" alt="<?= e($p['title']) ?>"><span class="sh-zoom-hint" aria-hidden="true"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.6-3.6M11 8v6M8 11h6"/></svg><b>Увеличить</b></span></button><?php else: ?><img id="shMainImg" src="<?= e($main) ?>" alt="<?= e($p['title']) ?>"><?php endif; ?>
                        <div class="card-badges">
                            <?php if ($p['badge'] !== ''): ?><span class="tag tag-badge"><?= e($p['badge']) ?></span><?php endif; ?>
                            <?php if ($pct > 0): ?><span class="tag tag-sale">−<?= $pct ?>%</span><?php endif; ?>
                        </div>
                        <?php if ($p['demo_url'] !== ''): ?>
                        <a class="modal-demo-float" href="<?= e($p['demo_url']) ?>" target="_blank" rel="noopener">
                            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><path d="M15 3h6v6"/><path d="M10 14L21 3"/></svg>
                            <?= te('modal_demo_float') ?>
                        </a>
                        <?php endif; ?>
                    </div>
                    <?php if (count($imgs) > 1): ?>
                    <div class="sh-thumbs">
                        <?php foreach ($imgs as $k => $img): ?>
                        <button type="button" class="sh-thumb<?= $k === 0 ? ' active' : '' ?>" data-i="<?= $k ?>" data-src="<?= e($img) ?>" aria-label="Фото <?= $k + 1 ?>">
                            <img src="<?= e($img) ?>" alt="" loading="lazy">
                        </button>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="sh-info reveal">
                    <span class="card-cat"><?= e($p['category']) ?></span>
                    <h1><?= e($p['title']) ?></h1>
                    <?php if ($p['short_desc'] !== ''): ?><p class="sh-lead"><?= e($p['short_desc']) ?></p><?php endif; ?>

                    <?php if (trim((string)($p['promo'] ?? '')) !== ''): ?>
                    <div class="sh-promo"><span>✦</span><?= e((string)$p['promo']) ?></div>
                    <?php endif; ?>

                    <div class="sh-price-row">
                        <div class="price">
                            <?php if ($pct > 0): ?><span class="price-old"><?= money((int)$p['old_price']) ?></span><?php endif; ?>
                            <span class="price-now"><?= money((int)$p['price']) ?></span>
                        </div>
                        <span class="modal-price-note"><?= te('modal_price_note') ?></span>
                    </div>

                    <?php foreach ($paras as $para): if (trim($para) === '') continue; ?>
                    <p class="sh-para"><?= nl2br(e(trim($para))) ?></p>
                    <?php endforeach; ?>

                    <?php if ($feats): ?>
                    <h2 class="sh-sub">Что входит в сайт</h2>
                    <ul class="modal-feats sh-feats">
                        <?php foreach ($feats as $f): ?><li><?= e($f) ?></li><?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                </div>
            </div>

            <aside class="sh-right">
                <div class="sh-buy reveal">
                    <span class="kicker">покупка</span>
                    <h2>Как купить этот сайт</h2>
                    <div class="sh-buy-price">
                        <div class="price">
                            <?php if ($pct > 0): ?><span class="price-old"><?= money((int)$p['old_price']) ?></span><?php endif; ?>
                            <span class="price-now"><?= money((int)$p['price']) ?></span>
                        </div>
                        <?php if ($pct > 0): ?><span class="tag tag-sale">выгода <?= money((int)$p['old_price'] - (int)$p['price']) ?></span><?php endif; ?>
                    </div>
                    <button class="btn btn-primary btn-lg sh-buy-btn"<?= $v['salesOpen'] ? ' data-buy="' . (int)$p['id'] . '"' : ' disabled aria-disabled="true" title="' . e($v['pauseMsg']) . '" data-buy-paused="1"' ?>><?= $v['salesOpen'] ? te('modal_buy') : te('modal_buy_paused') ?></button>
                    <a class="btn btn-ghost sh-ask" href="<?= e($v['vk']) ?>" target="_blank" rel="noopener">Задать вопрос во ВКонтакте</a>

                    <ol class="sh-steps">
                        <li><b>Напишите мне.</b> Кнопка «Купить» откроет ВКонтакте и скопирует готовое сообщение — просто вставьте его в чат.</li>
                        <li><b>Обсудим детали.</b> Тексты, фото, контакты и цвета под ваш бренд — всё согласуем до старта.</li>
                        <li><b>Оплатите официально.</b> Я самозанятый: чек приходит сразу после оплаты.</li>
                        <li><b>Заберите сайт.</b> Через 1–3 рабочих дня — готовые файлы и помощь с размещением на хостинге.</li>
                    </ol>

                    <h3 class="sh-sub2">Что вы получите</h3>
                    <ul class="modal-feats sh-get">
                        <li>Готовые файлы сайта — ваши навсегда</li>
                        <li>Чек после каждой покупки</li>
                        <li>Договор для ИП и ООО — по запросу</li>
                        <li>Помощь с хостингом и базовой настройкой</li>
                        <li>Правки по ходу работы — без скрытых доплат</li>
                    </ul>

                    <p class="modal-legal">Оформляя заказ, вы принимаете <a href="/offer" target="_blank" rel="noopener">публичную оферту</a> и <a href="/privacy" target="_blank" rel="noopener">политику конфиденциальности</a>.</p>
                    <p class="sh-faq-link"><a href="/#faq">Частые вопросы о покупке, правках и хостинге <span aria-hidden="true">→</span></a></p>
                </div>
            </aside>
        </div>

        <?php if ($others): ?>
        <div class="sh-others reveal">
            <div class="sec-head">
                <span class="kicker">ещё варианты</span>
                <h2>Другие готовые сайты</h2>
            </div>
            <div class="sh-others-grid">
                <?php foreach ($others as $o): $opct = discount_pct($o); ?>
                <a class="sh-other-card" href="<?= e(product_url($o)) ?>">
                    <div class="sh-other-media"><img src="<?= e(image_url($o['image'])) ?>" alt="<?= e($o['title']) ?>" loading="lazy"></div>
                    <div class="sh-other-body">
                        <span class="card-cat"><?= e($o['category']) ?></span>
                        <b><?= e($o['title']) ?></b>
                        <span class="price"><span class="price-now"><?= money((int)$o['price']) ?></span><?php if ($opct > 0): ?><span class="price-old"><?= money((int)$o['old_price']) ?></span><?php endif; ?></span>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
            <a class="btn btn-ghost sh-all" href="/demos/">Смотреть весь каталог →</a>
        </div>
        <?php endif; ?>
    </div>
</section>

<?php if ($imgs): ?>
<div class="sh-lb" id="shLb" hidden role="dialog" aria-modal="true" aria-label="Просмотр фотографий: <?= e($p['title']) ?>">
    <?php if ($multi): ?><span class="sh-lb-count" id="shLbCount" aria-live="polite"></span><?php endif; ?>
    <button class="sh-lb-x" type="button" data-lb-close aria-label="Закрыть просмотр">&times;</button>
    <?php if ($multi): ?><button class="sh-lb-nav sh-lb-prev" id="shLbPrev" type="button" aria-label="Предыдущее фото">&#8249;</button><?php endif; ?>
    <div class="sh-lb-stage" id="shLbStage"><img id="shLbImg" src="" alt="" draggable="false"></div>
    <?php if ($multi): ?><button class="sh-lb-nav sh-lb-next" id="shLbNext" type="button" aria-label="Следующее фото">&#8250;</button><?php endif; ?>
    <?php if ($multi): ?>
    <div class="sh-lb-thumbs" id="shLbThumbs">
        <?php foreach ($imgs as $k => $img): ?>
        <button type="button" class="sh-lb-thumb<?= $k === 0 ? ' active' : '' ?>" data-i="<?= $k ?>" aria-label="Фото <?= $k + 1 ?>"><img src="<?= e($img) ?>" alt="" loading="lazy"></button>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
<script type="application/json" id="shLbData"><?= $imgsJson ?></script>
<?php endif; ?>

<?php
aura_connect($v);
aura_bottom($v, <<<'HTML'
<script>
(function () {
  'use strict';
  var dataEl = document.getElementById('shLbData');
  var IMGS = [];
  try { IMGS = JSON.parse(dataEl ? dataEl.textContent : '[]') || []; } catch (e) { IMGS = []; }

  var main = document.getElementById('shMainImg');
  var pageThumbs = Array.prototype.slice.call(document.querySelectorAll('.sh-thumb'));
  var lb = document.getElementById('shLb');
  if (!main || !IMGS.length) return;

  var big = document.getElementById('shLbImg');
  var count = document.getElementById('shLbCount');
  var thumbBox = document.getElementById('shLbThumbs');
  var prevBtn = document.getElementById('shLbPrev');
  var nextBtn = document.getElementById('shLbNext');
  var openBtn = document.getElementById('shZoomBtn');
  var stage = document.getElementById('shLbStage');
  var many = IMGS.length > 1;
  var idx = 0;
  var lastFocus = null;
  var touch = null;
  var swipedAt = 0;

  function norm(i) { return ((i % IMGS.length) + IMGS.length) % IMGS.length; }

  function paintActive() {
    pageThumbs.forEach(function (t) {
      t.classList.toggle('active', parseInt(t.getAttribute('data-i'), 10) === idx);
    });
    if (thumbBox) {
      Array.prototype.forEach.call(thumbBox.children, function (b, k) {
        b.classList.toggle('active', k === idx);
      });
      var a = thumbBox.children[idx];
      if (a && a.scrollIntoView) { try { a.scrollIntoView({ block: 'nearest', inline: 'center' }); } catch (e) {} }
    }
  }

  function preload(i) {
    if (!many) return;
    var im = new Image();
    im.src = IMGS[norm(i)];
  }

  function setMain(src) {
    main.style.opacity = '0';
    setTimeout(function () {
      main.src = src;
      main.onload = function () { main.style.opacity = '1'; };
    }, 120);
  }

  function show(i, animate) {
    idx = norm(i);
    var src = IMGS[idx];
    if (big) {
      if (animate) {
        big.style.opacity = '0';
        setTimeout(function () { big.src = src; big.style.opacity = '1'; }, 110);
      } else {
        big.style.opacity = '1';
        big.src = src;
      }
      big.alt = 'Фото ' + (idx + 1) + ' из ' + IMGS.length;
    }
    if (count) count.textContent = (idx + 1) + ' / ' + IMGS.length;
    setMain(src);
    paintActive();
    preload(idx + 1);
    preload(idx - 1);
  }

  function openLb(i) {
    if (!lb) return;
    lastFocus = document.activeElement;
    lb.hidden = false;
    document.body.classList.add('modal-open');
    show(i === undefined ? idx : i, false);
    var x = lb.querySelector('.sh-lb-x');
    if (x) x.focus();
  }

  function closeLb() {
    if (!lb || lb.hidden) return;
    lb.hidden = true;
    document.body.classList.remove('modal-open');
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  function step(d) { if (many) show(idx + d, true); }

  if (openBtn) openBtn.addEventListener('click', function () { openLb(idx); });

  pageThumbs.forEach(function (t) {
    t.addEventListener('click', function () {
      idx = norm(parseInt(t.getAttribute('data-i'), 10) || 0);
      setMain(IMGS[idx]);
      paintActive();
      if (lb && !lb.hidden) show(idx, true);
    });
  });

  if (lb) {
    lb.addEventListener('click', function (e) {
      if (e.target.closest('[data-lb-close]')) { closeLb(); return; }
      if (Date.now() - swipedAt < 350) return; // не закрываем сразу после свайпа
      if (e.target.closest('.sh-lb-nav') || e.target.closest('.sh-lb-thumb')) return;
      if (e.target === big) return;
      closeLb();
    });

    if (prevBtn) prevBtn.addEventListener('click', function () { step(-1); });
    if (nextBtn) nextBtn.addEventListener('click', function () { step(1); });

    if (thumbBox) {
      thumbBox.addEventListener('click', function (e) {
        var b = e.target.closest('.sh-lb-thumb');
        if (!b) return;
        show(parseInt(b.getAttribute('data-i'), 10) || 0, true);
      });
    }

    document.addEventListener('keydown', function (e) {
      if (lb.hidden) return;
      if (e.key === 'Escape') { e.preventDefault(); closeLb(); }
      else if (e.key === 'ArrowLeft') { e.preventDefault(); step(-1); }
      else if (e.key === 'ArrowRight') { e.preventDefault(); step(1); }
    });

    if (stage && many) {
      stage.addEventListener('pointerdown', function (e) {
        touch = { x: e.clientX, y: e.clientY, id: e.pointerId };
      });
      stage.addEventListener('pointerup', function (e) {
        if (!touch || e.pointerId !== touch.id) return;
        var dx = e.clientX - touch.x;
        var dy = e.clientY - touch.y;
        touch = null;
        if (Math.abs(dx) > 44 && Math.abs(dx) > Math.abs(dy)) { step(dx < 0 ? 1 : -1); swipedAt = Date.now(); }
      });
      stage.addEventListener('pointercancel', function () { touch = null; });
    }
  }

  paintActive();
})();
</script>
HTML);
