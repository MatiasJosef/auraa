<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib/layout.php';

try {
    $v = aura_boot();
} catch (Throwable $ex) {
    error_log('[aura-demos] ' . $ex->getMessage());
    http_response_code(503);
    exit('<!DOCTYPE html><meta charset="utf-8"><title>Технические работы</title><body style="background:#0a0a12;color:#f2f2f8;font:16px/1.6 system-ui;display:grid;place-items:center;min-height:100vh"><div style="text-align:center"><h1>✦ Технические работы</h1><p>Сайт скоро вернётся.</p></div>');
}

$products   = $v['products'];
$categories = product_categories($products);
$count      = count($products);

aura_top($v, [
    'title'  => 'Готовые сайты — каталог шаблонов | ' . $v['brand'],
    'desc'   => 'Каталог готовых сайтов aura•sites: живые демо, цены и подробное описание каждого шаблона. Адаптация под ваш бренд за 1–3 рабочих дня.',
    'path'   => '/demos/',
    'active' => 'demos',
]);
?>
<section class="catalog dm-page" id="catalog">
    <div class="wrap">
        <nav class="crumbs reveal" aria-label="Хлебные крошки">
            <a href="/">Главная</a><span>✦</span><b>Готовые сайты</b>
        </nav>
        <div class="sec-head reveal">
            <span class="kicker"><?= te('cat_kicker') ?></span>
            <h1><?= te('cat_title') ?></h1>
            <p><?= te('cat_sub') ?></p>
            <?php if ($count): ?><p class="dm-count">✦ <?= $count ?> <?= $count % 10 === 1 && $count % 100 !== 11 ? 'готовый сайт' : (($count % 10 >= 2 && $count % 10 <= 4 && ($count % 100 < 12 || $count % 100 > 14)) ? 'готовых сайта' : 'готовых сайтов') ?> — у каждого есть живое демо и подробная страница</p><?php endif; ?>
        </div>

        <?php if ($categories): ?>
        <div class="filters reveal" role="tablist" aria-label="Фильтр по категориям">
            <button class="chip active" data-filter="all"><?= te('filter_all') ?></button>
            <?php foreach ($categories as $c): ?>
            <button class="chip" data-filter="<?= e($c) ?>"><?= e($c) ?></button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!$count): ?>
        <div class="empty reveal">
            <span>✦</span>
            <p><?= tr('empty_text') ?></p>
        </div>
        <?php else: ?>
        <div class="cards-grid dm-grid" id="cardsGrid">
            <?php foreach ($products as $i => $p): $pct = discount_pct($p); $href = product_url($p); ?>
            <article class="card reveal tilt" style="--d:<?= round(($i % 3) * .09, 2) ?>s" data-id="<?= (int)$p['id'] ?>" data-category="<?= e($p['category']) ?>" data-href="<?= e($href) ?>">
                <div class="card-media">
                    <img src="<?= e(image_url($p['image'])) ?>" alt="<?= e($p['title']) ?>" loading="lazy">
                    <div class="card-badges">
                        <?php if ($p['badge'] !== ''): ?><span class="tag tag-badge"><?= e($p['badge']) ?></span><?php endif; ?>
                        <?php if ($pct > 0): ?><span class="tag tag-sale">−<?= $pct ?>%</span><?php endif; ?>
                    </div>
                    <a class="card-overlay" href="<?= e($href) ?>"><span><?= te('card_more') ?></span></a>
                </div>
                <div class="card-body">
                    <span class="card-cat"><?= e($p['category']) ?></span>
                    <h3 class="card-title"><a href="<?= e($href) ?>"><?= e($p['title']) ?></a></h3>
                    <p class="card-desc"><?= e($p['short_desc']) ?></p>
                    <div class="card-foot">
                        <div class="price">
                            <?php if ($pct > 0): ?><span class="price-old"><?= money((int)$p['old_price']) ?></span><?php endif; ?>
                            <span class="price-now"><?= money((int)$p['price']) ?></span>
                        </div>
                        <div class="card-actions">
                            <?php if ($p['demo_url'] !== ''): ?>
                            <a class="btn-icon" href="<?= e($p['demo_url']) ?>" target="_blank" rel="noopener" title="<?= te('card_demo_hint') ?>" aria-label="Демо: <?= e($p['title']) ?>">
                                <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><path d="M15 3h6v6"/><path d="M10 14L21 3"/></svg>
                            </a>
                            <?php endif; ?>
                            <a class="btn btn-ghost btn-sm" href="<?= e($href) ?>">Подробнее</a>
                            <button class="btn btn-primary btn-sm"<?= $v['salesOpen'] ? ' data-buy="' . (int)$p['id'] . '"' : ' disabled aria-disabled="true" title="' . e($v['pauseMsg']) . '" data-buy-paused="1"' ?>><?= te('card_buy') ?></button>
                        </div>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<section class="dm-steps" aria-label="<?= e(t('demos_steps_title')) ?>">
    <div class="wrap">
        <div class="sec-head center reveal">
            <span class="kicker"><?= te('demos_steps_kicker') ?></span>
            <h2><?= te('demos_steps_title') ?></h2>
            <p><?= te('demos_steps_sub') ?></p>
        </div>
        <div class="dm-steps-grid reveal">
            <div class="dm-step">
                <span class="dm-step-n">01</span>
                <b><?= te('demos_step1_t') ?></b>
                <p><?= te('demos_step1_d') ?></p>
            </div>
            <div class="dm-step">
                <span class="dm-step-n">02</span>
                <b><?= te('demos_step2_t') ?></b>
                <p><?= te('demos_step2_d') ?></p>
            </div>
            <div class="dm-step">
                <span class="dm-step-n">03</span>
                <b><?= te('demos_step3_t') ?></b>
                <p><?= te('demos_step3_d') ?></p>
            </div>
        </div>
        <?php if (trim((string)t('demos_note')) !== ''): ?>
        <p class="dm-steps-note reveal"><?= tr('demos_note') ?> <a href="/#faq">Открыть вопросы и ответы <span aria-hidden="true">→</span></a></p>
        <?php endif; ?>
    </div>
</section>

<?php
aura_connect($v, ['cta' => true]);
aura_bottom($v, <<<'HTML'
<script>
document.addEventListener('click', e => {
  const card = e.target.closest('.dm-grid .card');
  if (!card || e.target.closest('a,button')) return;
  location.href = card.dataset.href;
});
</script>
HTML);
