<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/reviews.php';
require_once __DIR__ . '/lib/works.php';
require_once __DIR__ . '/lib/catalog.php';
require_once __DIR__ . '/lib/account.php';
require_once __DIR__ . '/lib/livechat.php';

if (!is_installed()) redirect('/install.php');

try {
    catalog_pages_schema();
    $products = active_products();
    $salesOpen = sales_open();
    $vk = vk_url();
    $vkGroup = vk_group_url();
    $tg = tg_url();
    $contacts = contacts();
    $pauseMsg = pause_message();
    $ny = ny_enabled();
    $reviews = reviews_active();
    $works = works_active();
} catch (Throwable $ex) {
    error_log('[aura] ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine());
    $debug = false;
    try { $debug = !empty(cfg()['debug']); } catch (Throwable $e) {}
    http_response_code(503);
    $hint = $debug
        ? '<p style="opacity:.65;font-size:13px;max-width:640px">' . e($ex->getMessage()) . '</p>'
        : '';
    exit('<!DOCTYPE html><meta charset="utf-8"><title>Технические работы</title><body style="background:#0a0a12;color:#f2f2f8;font:16px/1.6 system-ui;display:grid;place-items:center;min-height:100vh"><div style="text-align:center"><h1>✦ Технические работы</h1><p>Сайт скоро вернётся.</p>' . $hint . '</div>');
}

$accUser = null; $accIsDev = false;
try {
    acc_boot();
    $accUser = acc_user();
    $accIsDev = acc_is_dev($accUser);
} catch (Throwable $ex) {
    error_log('[aura-acc] ' . $ex->getMessage());
}

if ($salesOpen) admin_session();

$brand = cfg()['brand'];
$siteUrl = rtrim(cfg()['site_url'], '/');
$categories = product_categories($products);
$count = count($products);
$worksCount = count($works);
$minPrice = $count ? min(array_map(fn($p) => (int)$p['price'], $products)) : 0;

$productsJson = [];
foreach ($products as $p) {
    $productsJson[] = [
        'id'       => (int)$p['id'],
        'title'    => $p['title'],
        'priceFmt' => money((int)$p['price']),
    ];
}
$worksJson = [];
foreach ($works as $w) {
    $worksJson[] = [
        'id'    => (int)$w['id'],
        'title' => $w['title'],
        'tag'   => (string)$w['tag'],
        'desc'  => (string)$w['description'],
        'url'   => (string)$w['url'],
        'imgs'  => array_map('image_url', work_gallery($w)),
    ];
}
$dataJson = json_encode([
    'products'  => $productsJson,
    'works'     => $worksJson,
    'salesOpen' => $salesOpen,
    'vk'        => $vk,
    'pauseMsg'  => $pauseMsg,
    'siteUrl'   => $siteUrl,
    'ny'        => $ny,
    'txt'       => texts_for_js(),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

function buy_attrs(bool $open, string $buyId): string
{
    if ($open) return ' data-buy="' . e($buyId) . '"';
    return ' disabled aria-disabled="true" title="' . e(pause_message()) . '" data-buy-paused="1"';
}

$bodyClass = trim(($salesOpen ? '' : 'has-pause') . ' ' . ($ny ? 'ny' : ''));
?><!DOCTYPE html>
<html lang="ru" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" id="themeColor" content="#08080f">
<meta name="color-scheme" content="dark light">
<script>
(function(){try{var t=localStorage.getItem('aura_theme');if(t!=='light'&&t!=='dark'){t=window.matchMedia&&matchMedia('(prefers-color-scheme: light)').matches?'light':'dark';}document.documentElement.setAttribute('data-theme',t);}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();
</script>
<script>
(function(){try{
  if(sessionStorage.getItem('aura_intro')==='1')return;
  if(matchMedia('(prefers-reduced-motion: reduce)').matches)return;
  document.documentElement.classList.add('aura-boot');
  setTimeout(function(){var h=document.documentElement;if(h.classList.contains('aura-boot')&&!h.classList.contains('aura-done')){h.classList.remove('aura-boot');var l=document.getElementById('auraLoader');if(l)l.remove();}},9000);
}catch(e){}})();
</script>
<link rel="stylesheet" href="/assets/css/aura-loader.css?v=<?= @filemtime(__DIR__ . '/assets/css/aura-loader.css') ?: 1 ?>">
<title><?= e($brand) ?> — <?= te('meta_title') ?></title>
<meta name="description" content="<?= te('meta_desc') ?>">
<link rel="canonical" href="<?= e($siteUrl) ?>/">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($brand) ?> — <?= te('og_title') ?>">
<meta property="og:description" content="<?= te('og_desc') ?>">
<meta property="og:image" content="<?= e($siteUrl) ?>/assets/img/og.jpg">
<meta property="og:url" content="<?= e($siteUrl) ?>/">
<?= icons_head() ?>
<?= font_preload() ?>
<link rel="preload" as="image" href="/uploads/seed/coffee.jpg" fetchpriority="high">
<link rel="stylesheet" href="/assets/fonts/fonts.css">
<link rel="stylesheet" href="/assets/css/style.min.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.min.css') ?: 1 ?>">
<?php
/* Микроразметка FAQPage для поисковиков — строится из тех же вопросов, что видит посетитель. */
$faqLd = [];
for ($i = 1; $i <= 11; $i++) {
    $q = trim((string)t("faq{$i}_q"));
    if ($q === '') continue;
    $plain = static function (string $s): string {
        return trim((string)preg_replace('/\s+/u', ' ', str_replace(['[br]', '[b]', '[/b]', '[i]', '[/i]', '[grad]', '[/grad]'], ' ', $s)));
    };
    $faqLd[] = [
        '@type'          => 'Question',
        'name'           => $plain($q),
        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $plain((string)t("faq{$i}_a"))],
    ];
}
if ($faqLd): ?>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faqLd], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endif; ?>
<?php metrika_snippet(); ?>
</head>
<body class="<?= e($bodyClass) ?>">
<div id="auraLoader" aria-hidden="true">
    <div class="al-aurora"></div>
    <canvas id="alCanvas"></canvas>
    <div class="al-flash"></div>
    <div class="al-tag"><b>aura</b> · загрузка</div>
    <div class="al-skip"><span class="al-skip-more">нажмите, чтобы </span>пропустить</div>
    <div class="al-bottom">
        <div class="al-pct"><b>0</b><i>%</i></div>
        <div class="al-status">загружаем сайт</div>
    </div>
    <div class="al-bar"><b></b></div>
</div>
<script src="/assets/js/aura-loader.js?v=<?= @filemtime(__DIR__ . '/assets/js/aura-loader.js') ?: 1 ?>" defer></script>
<?php if ($ny): ?><script>try{if(localStorage.getItem('aura_ny')==='0')document.body.classList.remove('ny')}catch(e){}</script><?php endif; ?>

<?php if (!$salesOpen): ?>
<div class="pause-banner" role="status">
    <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><rect x="6" y="5" width="4" height="14" rx="1.5"/><rect x="14" y="5" width="4" height="14" rx="1.5"/></svg>
    <b><?= e($pauseMsg) ?></b>
    <span class="pause-sub"><?= te('pause_sub') ?></span>
</div>
<?php endif; ?>

<header class="site-head" id="siteHead">
    <div class="wrap head-in">
        <a class="logo" href="#top" aria-label="<?= e($brand) ?> — на главную">
            <svg class="logo-mark" viewBox="0 0 32 32" width="26" height="26" aria-hidden="true">
                <defs><linearGradient id="lg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#8b5cf6"/><stop offset="1" stop-color="#22d3ee"/></linearGradient></defs>
                <path fill="url(#lg)" d="M16 2c1.2 6.8 3.4 9.6 10.6 11.4v5.2C19.4 20.4 17.2 23.2 16 30c-1.2-6.8-3.4-9.6-10.6-11.4v-5.2C12.6 11.6 14.8 8.8 16 2z"/>
            </svg>
            <span class="logo-text">aura<b>•sites</b></span>
        </a>
        <nav class="head-nav" aria-label="Разделы">
            <a href="/demos/"><?= te('nav_catalog') ?></a>
            <a href="#process"><?= te('nav_process') ?></a>
            <?php if ($works): ?><a href="#works">Наши работы</a><?php endif; ?>
            <?php if ($reviews): ?><a href="#reviews"><?= te('nav_reviews') ?></a><?php endif; ?>
            <a href="#custom"><?= te('nav_custom') ?></a>
            <a href="#faq"><?= te('nav_faq') ?></a>
            <a href="#connect"><?= te('nav_connect') ?></a>
        </nav>
        <div class="head-actions">
            <?php if (vk_group_url() !== ''): ?>
            <a class="head-ico" href="<?= e(vk_group_url()) ?>" target="_blank" rel="noopener" title="<?= te('vk_group_label') ?>" aria-label="<?= te('vk_group_label') ?>">
                <?= contact_icon('vk') ?>
            </a>
            <?php endif; ?>
            <?php if ($tg !== ''): ?>
            <a class="head-ico" href="<?= e($tg) ?>" target="_blank" rel="noopener" title="<?= te('tg_label') ?>" aria-label="<?= te('tg_label') ?>">
                <?= contact_icon('tg') ?>
            </a>
            <?php endif; ?>
            <a class="btn btn-ghost btn-sm head-vk" href="<?= e($vk) ?>" target="_blank" rel="noopener">
                <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" aria-hidden="true"><path d="M12.8 17.2c-5.4 0-8.6-3.8-8.7-10h2.7c.1 4.6 2.2 6.5 3.8 6.9V7.2h2.6v3.9c1.6-.2 3.3-2 3.9-3.9h2.6c-.4 2.3-2.1 4.1-3.3 4.9 1.2.6 3.1 2.2 3.9 5.1h-2.9c-.6-1.9-2.1-3.4-4.2-3.6v3.6h-.4z"/></svg>
                <?= te('head_vk_btn') ?>
            </a>
            <?php if ($accUser): ?>
            <a class="acc-user-pill" href="/account" title="Личный кабинет">
                <span class="acc-user-ava"><?= acc_avatar_inner($accUser) ?></span>
                <span class="acc-user-name"><?= e((string)$accUser['name'] !== '' ? (string)$accUser['name'] : 'Кабинет') ?></span>
            </a>
            <?php else: ?>
            <a class="btn btn-ghost btn-sm head-auth" href="/login">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/></svg>
                Войти
            </a>
            <?php endif; ?>
            <button class="theme-toggle" id="themeToggle" type="button" aria-label="<?= te('theme_btn_light') ?>" title="<?= te('theme_btn_light') ?>" aria-pressed="false">
                <svg class="ico-sun" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4.1"/><path d="M12 2.6v2.1M12 19.3v2.1M4.6 4.6l1.5 1.5M17.9 17.9l1.5 1.5M2.6 12h2.1M19.3 12h2.1M4.6 19.4l1.5-1.5M17.9 6.1l1.5-1.5"/></svg>
                <svg class="ico-moon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 14.2A8.4 8.4 0 0 1 9.8 3.5 8.5 8.5 0 1 0 20.5 14.2z"/></svg>
            </button>
            <button class="burger" id="burger" aria-label="Меню" aria-expanded="false"><span></span><span></span></button>
        </div>
    </div>
    <nav class="mobile-nav" id="mobileNav" aria-label="Мобильное меню">
        <a href="/demos/"><?= te('nav_catalog') ?></a>
        <a href="#process"><?= te('nav_process') ?></a>
        <?php if ($works): ?><a href="#works">Наши работы</a><?php endif; ?>
            <?php if ($reviews): ?><a href="#reviews"><?= te('nav_reviews') ?></a><?php endif; ?>
        <a href="#custom"><?= te('nav_custom') ?></a>
        <a href="#faq"><?= te('nav_faq') ?></a>
        <a href="#connect"><?= te('nav_connect') ?></a>
        <?php if ($accUser): ?>
        <a href="/account">Личный кабинет</a>
        <?php else: ?>
        <a href="/login">Войти</a>
        <a href="/register">Регистрация</a>
        <?php endif; ?>
        <?php foreach ($contacts as $c): ?>
        <a class="contact-link" href="<?= e($c['url']) ?>" target="_blank" rel="noopener"><?= e($c['label']) ?></a>
        <?php endforeach; ?>
    </nav>
</header>

<?php if ($ny): ?>
<div class="ny-garland" id="nyGarland" aria-hidden="true"></div>
<canvas class="ny-snow" id="nySnow" aria-hidden="true"></canvas>
<?php endif; ?>

<main id="top">
<?php
$auraBlocks = [
    'hero' => function () use ($salesOpen, $ny, $count, $minPrice) { ?>
    <section class="hero">
        <div class="hero-bg" aria-hidden="true">
            <div class="blob b1"></div>
            <div class="blob b2"></div>
            <div class="blob b3"></div>
            <div class="grid-overlay"></div>
        </div>
        <div class="wrap hero-grid">
            <div class="hero-copy">
                <div class="hero-pills">
                    <div class="status-pill reveal <?= $salesOpen ? '' : 'paused' ?>">
                        <span class="dot"></span>
                        <?= $salesOpen ? te('hero_status_open') : te('hero_status_paused') ?>
                    </div>
                    <?php if ($ny): ?>
                    <div class="ny-ribbon reveal" style="--d:.05s"><span aria-hidden="true">🎄</span><?= te('ny_ribbon') ?><i aria-hidden="true">✦</i></div>
                    <?php endif; ?>
                </div>
                <h1 class="hero-title reveal" style="--d:.08s"><?= te('hero_title_1') ?><br><span class="grad"><?= te('hero_title_2') ?></span><span class="spark">✦</span></h1>
                <p class="hero-sub reveal" style="--d:.16s"><?= tr('hero_sub') ?></p>
                <div class="hero-cta reveal" style="--d:.24s">
                    <a class="btn btn-primary btn-lg" href="#catalog">
                        <?= te('hero_btn_catalog') ?>
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14m0 0l-6-6m6 6l6-6"/></svg>
                    </a>
                    <button class="btn btn-outline btn-lg"<?= buy_attrs($salesOpen, 'custom') ?>>
                        <?= te('hero_btn_order') ?>
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m0 0l-6-6m6 6l-6 6"/></svg>
                    </button>
                </div>
                <div class="hero-stats reveal" style="--d:.32s">
                    <div class="stat"><b data-count="<?= $count ?>">0</b><span><?= te('hero_stat1_label') ?></span></div>
                    <div class="stat"><b>от&nbsp;<span data-count="<?= $minPrice ?>">0</span>&nbsp;₽</b><span><?= te('hero_stat2_label') ?></span></div>
                    <div class="stat"><b><?= te('hero_stat3_value') ?></b><span><?= te('hero_stat3_label') ?></span></div>
                </div>
            </div>
            <div class="hero-visual reveal" style="--d:.2s" aria-hidden="true">
                <div class="browser-card bc1 tilt">
                    <div class="bc-bar"><i></i><i></i><i></i><span><?= te('hero_card1') ?></span></div>
                    <img src="/uploads/seed/coffee.jpg" alt="" width="1104" height="973" loading="eager" decoding="async" fetchpriority="high">
                </div>
                <div class="browser-card bc2 tilt">
                    <div class="bc-bar"><i></i><i></i><i></i><span><?= te('hero_card2') ?></span></div>
                    <img src="/uploads/seed/master.jpg" alt="" width="1201" height="956" loading="lazy" decoding="async">
                </div>
                <div class="browser-card bc3 tilt">
                    <div class="bc-bar"><i></i><i></i><i></i><span><?= te('hero_card3') ?></span></div>
                    <img src="/uploads/seed/ai.jpg" alt="" width="1070" height="959" loading="lazy" decoding="async">
                </div>
                <div class="float-chip fc1"><?= te('hero_chip1') ?></div>
                <div class="float-chip fc2"><?= te('hero_chip2') ?></div>
            </div>
        </div>
        <div class="marquee" aria-hidden="true">
            <div class="marquee-track">
                <?php
                $items = array_values(array_filter(array_map('trim', explode("\n", t('marquee_items')))));
                $line = '';
                foreach ($items as $it) $line .= '<span>' . e($it) . '</span><i>✦</i>';
                echo $line . $line;
                ?>
            </div>
        </div>
    </section>
    <?php },
    'catalog' => function () use ($products, $categories, $count, $salesOpen) { ?>
    <section class="catalog" id="catalog">
        <div class="wrap">
            <div class="sec-head reveal">
                <span class="kicker"><?= te('cat_kicker') ?></span>
                <h2><?= te('cat_title') ?></h2>
                <p><?= te('cat_sub') ?></p>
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
            <div class="cards-grid<?= $count > 6 ? ' cards-grid--scroll' : '' ?>" id="cardsGrid">
                <?php foreach ($products as $i => $p): $pct = discount_pct($p); ?>
                <article class="card reveal tilt" style="--d:<?= round(($i % 3) * .09, 2) ?>s" data-id="<?= (int)$p['id'] ?>" data-category="<?= e($p['category']) ?>" data-href="<?= e(product_url($p)) ?>">
                    <div class="card-media">
                        <img src="<?= e(image_url($p['image'])) ?>" alt="<?= e($p['title']) ?>" loading="lazy">
                        <div class="card-badges">
                            <?php if ($p['badge'] !== ''): ?><span class="tag tag-badge"><?= e($p['badge']) ?></span><?php endif; ?>
                            <?php if ($pct > 0): ?><span class="tag tag-sale">−<?= $pct ?>%</span><?php endif; ?>
                        </div>
                        <a class="card-overlay" href="<?= e(product_url($p)) ?>"><span><?= te('card_more') ?></span></a>
                    </div>
                    <div class="card-body">
                        <span class="card-cat"><?= e($p['category']) ?></span>
                        <h3 class="card-title"><?= e($p['title']) ?></h3>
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
                                <a class="btn btn-ghost btn-sm" href="<?= e(product_url($p)) ?>">Подробнее</a>
                                <button class="btn btn-primary btn-sm"<?= buy_attrs($salesOpen, (string)$p['id']) ?>><?= te('card_buy') ?></button>
                            </div>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php if ($count > 1): ?>
            <div class="catalog-nav<?= $count > 6 ? ' catalog-nav--wide' : '' ?>">
                <button class="works-arrow" id="catPrev" type="button" aria-label="Предыдущий сайт">&#8249;</button>
                <button class="works-arrow" id="catNext" type="button" aria-label="Следующий сайт">&#8250;</button>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
    <?php },
    'process' => function () { ?>
    <section class="process" id="process">
        <div class="wrap">
            <div class="sec-head center reveal">
                <span class="kicker"><?= te('proc_kicker') ?></span>
                <h2><?= te('proc_title') ?></h2>
                <p><?= te('proc_sub') ?></p>
            </div>
            <div class="steps">
                <?php for ($s = 1; $s <= 3; $s++): ?>
                <div class="step reveal" style="--d:<?= ($s - 1) * .1 ?>s"><span class="step-num">0<?= $s ?></span><h3><?= te("step{$s}_t") ?></h3><p><?= te("step{$s}_d") ?></p></div>
                <?php endfor; ?>
            </div>
        </div>
    </section>
    <?php },
    'works' => function () use ($works, $worksCount) { ?>
    <?php if ($works): ?>
    <section class="works" id="works">
        <div class="wrap">
            <div class="sec-head center reveal">
                <span class="kicker">Портфолио</span>
                <h2>Наши работы</h2>
                <p>Сайты, которые мы уже сделали. Заходите и смотрите вживую — всё работает.</p>
            </div>
            <div class="works-grid<?= $worksCount < 3 ? ' works-grid--center' : ($worksCount > 6 ? ' works-grid--scroll' : '') ?>">
                <?php foreach ($works as $i => $w): $wUrl = (string)$w['url']; ?>
                <article class="card reveal tilt<?= $wUrl === '' ? ' is-dead' : '' ?>" style="--d:<?= round(($i % 3) * .09, 2) ?>s" data-work="<?= (int)$w['id'] ?>" tabindex="0" role="button" aria-label="Подробнее о работе: <?= e($w['title']) ?>">
                    <div class="card-media">
                        <?php if ($w['image'] !== ''): ?><img src="<?= e(image_url($w['image'])) ?>" alt="<?= e($w['title']) ?>" loading="lazy"><?php else: ?><span class="work-noimg">✦</span><?php endif; ?>
                        <?php if ($w['tag'] !== ''): ?><div class="card-badges"><span class="tag tag-badge"><?= e($w['tag']) ?></span></div><?php endif; ?>
                        <span class="card-overlay"><span>Подробнее</span></span>
                        <?php if ($wUrl === ''): ?><span class="work-dead">Демосайт недоступен</span><?php endif; ?>
                    </div>
                    <div class="card-body">
                        <span class="card-cat"><?= e($w['tag'] !== '' ? $w['tag'] : 'Портфолио') ?></span>
                        <h3 class="card-title"><?= e($w['title']) ?></h3>
                        <?php if ((string)$w['description'] !== ''): ?><p class="card-desc"><?= e($w['description']) ?></p><?php endif; ?>
                        <div class="card-foot">
                            <div class="card-actions">
                                <?php if ($wUrl !== ''): ?>
                                <a class="btn-icon" href="<?= e($wUrl) ?>" target="_blank" rel="noopener" title="Открыть сайт" aria-label="Открыть сайт: <?= e($w['title']) ?>">
                                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><path d="M15 3h6v6"/><path d="M10 14L21 3"/></svg>
                                </a>
                                <?php endif; ?>
                                <button class="btn btn-ghost btn-sm" type="button" data-work-open="<?= (int)$w['id'] ?>">Подробнее</button>
                            </div>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <div class="works-nav<?= $worksCount > 6 ? ' works-nav--wide' : '' ?>">
                <button class="works-arrow" id="worksPrev" type="button" aria-label="Предыдущая работа">&#8249;</button>
                <button class="works-arrow" id="worksNext" type="button" aria-label="Следующая работа">&#8250;</button>
            </div>
        </div>
    </section>
    <?php endif; ?>
    <?php },
    'reviews' => function () use ($reviews) { ?>
    <?php if ($reviews): ?>
    <section class="reviews" id="reviews">
        <div class="wrap">
            <div class="sec-head center reveal">
                <span class="kicker"><?= te('rev_kicker') ?></span>
                <h2><?= te('rev_title') ?></h2>
                <p><?= te('rev_sub') ?></p>
            </div>
            <div class="reviews-grid">
                <?php foreach ($reviews as $i => $r): $stars = max(1, min(5, (int)$r['rating'])); ?>
                <article class="review-card reveal" style="--d:<?= round(($i % 3) * .09, 2) ?>s">
                    <div class="review-top">
                        <span class="review-stars" aria-label="Оценка <?= $stars ?> из 5"><?= str_repeat('★', $stars) ?><i><?= str_repeat('★', 5 - $stars) ?></i></span>
                        <?php if ($r['review_date'] !== ''): ?><span class="review-date"><?= e(review_date_fmt($r['review_date'])) ?></span><?php endif; ?>
                    </div>
                    <p class="review-text"><?= nl2br(e($r['text'])) ?></p>
                    <div class="review-foot">
                        <span class="review-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($r['author'], 0, 1))) ?></span>
                        <span class="review-author"><?= e($r['author']) ?></span>
                        <?php if ($r['link'] !== ''): ?>
                        <a class="review-link" href="<?= e($r['link']) ?>" target="_blank" rel="noopener"><?= e(review_source_label($r['link'])) ?> ↗</a>
                        <?php endif; ?>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <p class="reviews-note reveal"><?= tr('rev_note') ?></p>
        </div>
    </section>
    <?php endif; ?>
    <?php },
    'custom' => function () use ($salesOpen) { ?>
    <section class="custom" id="custom">
        <div class="wrap">
            <div class="custom-panel reveal">
                <div class="custom-copy">
                    <span class="kicker"><?= te('custom_kicker') ?></span>
                    <h2><?= tr('custom_title') ?></h2>
                    <p><?= te('custom_text') ?></p>
                    <button class="btn btn-primary btn-lg"<?= buy_attrs($salesOpen, 'custom') ?>>
                        <?= te('custom_btn') ?>
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m0 0l-6-6m6 6l-6 6"/></svg>
                    </button>
                    <span class="custom-note"><?= te('custom_note') ?></span>
                </div>
                <div class="tiers">
                    <?php for ($i = 1; $i <= 3; $i++): ?>
                    <div class="tier<?= $i === 2 ? ' hot' : '' ?>">
                        <div class="tier-top"><h3><?= te("tier{$i}_t") ?></h3><b><?= te("tier{$i}_p") ?></b></div>
                        <p><?= te("tier{$i}_d") ?></p>
                        <span class="tier-time"><?= te("tier{$i}_time") ?></span>
                    </div>
                    <?php endfor; ?>
                </div>
            </div>
        </div>
    </section>
    <?php },
    'lead' => function () use ($salesOpen) { ?>
    <?php if ($salesOpen): ?>
    <section class="lead" id="lead">
        <div class="wrap narrow">
            <div class="lead-box reveal">
                <div class="sec-head center" style="margin-bottom:26px">
                    <span class="kicker">Быстрая заявка</span>
                    <h2>Оставьте заявку — ответим в течение часа</h2>
                    <p>Не хотите писать в соцсети? Заполните форму, и мы свяжемся с вами сами.</p>
                </div>
                <form class="lead-form" id="leadForm" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="ts" value="<?= time() ?>">
                    <input type="text" name="website" class="lead-hp" tabindex="-1" autocomplete="off" aria-hidden="true">
                    <div class="lead-row">
                        <input type="text" name="name" maxlength="120" placeholder="Ваше имя" required>
                        <input type="text" name="contact" maxlength="255" placeholder="@telegram или VK" required>
                    </div>
                    <textarea name="message" rows="3" maxlength="1000" placeholder="Какой сайт вам нужен? (необязательно)"></textarea>
                    <div class="lead-foot">
                        <button type="submit" class="btn btn-primary btn-lg">Отправить заявку</button>
                        <span class="lead-legal">Нажимая кнопку, вы соглашаетесь с <a href="/privacy" target="_blank" rel="noopener">политикой конфиденциальности</a></span>
                    </div>
                    <p class="lead-msg" id="leadMsg" role="status"></p>
                </form>
                <div class="lead-done" id="leadDone" hidden>
                    <span>✦</span>
                    <h3>Заявка отправлена!</h3>
                    <p>Мы свяжемся с вами в ближайшее время — обычно в течение часа в рабочие часы.</p>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>
    <?php },
    'faq' => function () { ?>
    <section class="faq" id="faq">
        <div class="wrap narrow">
            <div class="sec-head center reveal">
                <span class="kicker"><?= te('faq_kicker') ?></span>
                <h2><?= te('faq_title') ?></h2>
            </div>
            <div class="faq-list">
                <?php for ($i = 1; $i <= 11; $i++): if (trim(t("faq{$i}_q")) === '') continue; ?>
                <div class="faq-item reveal">
                    <button class="faq-q" aria-expanded="false"><?= te("faq{$i}_q") ?><span class="faq-ico"></span></button>
                    <div class="faq-a"><p><?= tr("faq{$i}_a") ?></p></div>
                </div>
                <?php endfor; ?>
            </div>
            <?php if (trim((string)t('faq_note')) !== ''): ?>
            <p class="faq-note reveal"><?= tr('faq_note') ?> <a href="#connect">Задать вопрос <span aria-hidden="true">→</span></a></p>
            <?php endif; ?>
        </div>
    </section>
    <?php },
    'connect' => function () use ($vk, $tg, $vkGroup, $salesOpen, $pauseMsg, $ny) { $mail = seller_email(); ?>
    <section class="connect" id="connect">
        <div class="wrap">
            <div class="connect-box reveal">
                <?php if ($ny): ?>
                <svg class="ny-drift" viewBox="0 0 1200 24" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0H1200V8C1100 14 1020 6 920 10S760 16 660 11S500 4 400 9S240 16 140 11S60 6 0 10Z" fill="rgba(238,247,255,.97)"/></svg>
                <?php endif; ?>
                <div class="cta-glow" aria-hidden="true"></div>
                <div class="sec-head center">
                    <span class="kicker"><?= te('connect_kicker') ?></span>
                    <h2><?= te('connect_title') ?></h2>
                    <p><?= te('connect_sub') ?></p>
                </div>
                <div class="connect-grid">
                    <?php if ($vk !== ''): ?>
                    <a class="connect-card dm" href="<?= e($vk) ?>" target="_blank" rel="noopener">
                        <span class="connect-top">
                            <span class="connect-ico"><?= contact_icon('vk') ?></span>
                            <span class="connect-badge"><?= te('connect_vk_badge') ?></span>
                        </span>
                        <span class="connect-body">
                            <span class="connect-title"><?= te('connect_vk_title') ?></span>
                            <span class="connect-handle"><?= e(contact_handle($vk)) ?></span>
                            <span class="connect-desc"><?= te('connect_vk_desc') ?></span>
                        </span>
                        <span class="connect-btn"><?= te('connect_vk_btn') ?><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h13m0 0l-5-5m5 5l-5 5"/></svg></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($tg !== ''): ?>
                    <a class="connect-card tg" href="<?= e($tg) ?>" target="_blank" rel="noopener">
                        <span class="connect-top">
                            <span class="connect-ico"><?= contact_icon('tg') ?></span>
                            <span class="connect-badge"><?= te('connect_tg_badge') ?></span>
                        </span>
                        <span class="connect-body">
                            <span class="connect-title"><?= te('connect_tg_title') ?></span>
                            <span class="connect-handle"><?= e(contact_handle($tg)) ?></span>
                            <span class="connect-desc"><?= te('connect_tg_desc') ?></span>
                        </span>
                        <span class="connect-btn"><?= te('connect_tg_btn') ?><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h13m0 0l-5-5m5 5l-5 5"/></svg></span>
                    </a>
                    <?php endif; ?>
                </div>
                <?php if ($vkGroup !== '' || $mail !== ''): ?>
                <div class="connect-alt">
                    <span class="connect-alt-or">или</span>
                    <?php if ($vkGroup !== ''): ?>
                    <a class="connect-alt-link" href="<?= e($vkGroup) ?>" target="_blank" rel="noopener">
                        <?= contact_icon('vk') ?>
                        <span><?= te('connect_group_label') ?></span>
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17L17 7M9 7h8v8"/></svg>
                    </a>
                    <?php endif; ?>
                    <?php if ($mail !== ''): ?>
                    <a class="connect-alt-link" href="mailto:<?= e($mail) ?>">
                        <?= contact_icon('email') ?>
                        <span><?= e($mail) ?></span>
                    </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <p class="connect-note"><?= tr('connect_note') ?></p>
                <?php if (!$salesOpen): ?><span class="cta-paused"><?= e($pauseMsg) ?> <?= te('connect_paused') ?></span><?php endif; ?>
            </div>
        </div>
    </section>
    <?php },
];
foreach (home_blocks() as $auraBlockId) {
    if (isset($auraBlocks[$auraBlockId])) $auraBlocks[$auraBlockId]();
}
?>
</main>

<footer class="site-foot">
    <?php if ($ny): ?>
    <svg class="ny-drift foot" viewBox="0 0 1200 24" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0H1200V8C1100 14 1020 6 920 10S760 16 660 11S500 4 400 9S240 16 140 11S60 6 0 10Z" fill="rgba(238,247,255,.97)"/></svg>
    <?php endif; ?>
    <div class="wrap foot-grid">
        <div class="foot-brand">
            <span class="logo-text">aura<b>•sites</b></span>
            <p><?= tr('foot_tagline') ?></p>
        </div>
        <nav class="foot-nav" aria-label="Подвал">
            <a href="/demos/"><?= te('nav_catalog') ?></a>
            <a href="#process"><?= te('nav_process') ?></a>
            <?php if ($works): ?><a href="#works">Наши работы</a><?php endif; ?>
            <?php if ($reviews): ?><a href="#reviews"><?= te('nav_reviews') ?></a><?php endif; ?>
            <a href="#custom"><?= te('nav_custom') ?></a>
            <a href="#faq"><?= te('nav_faq') ?></a>
            <a href="#connect"><?= te('nav_connect') ?></a>
            <a href="<?= $accUser ? '/account' : '/login' ?>"><?= $accUser ? 'Личный кабинет' : 'Войти в кабинет' ?></a>
        </nav>
        <div class="foot-contact">
            <span class="foot-col-title"><?= te('foot_contacts_title') ?></span>
            <div class="contact-list">
                <?php foreach ($contacts as $c): ?>
                <a class="contact-item" data-type="<?= e($c['type']) ?>" href="<?= e($c['url']) ?>" target="_blank" rel="noopener">
                    <span class="contact-ico"><?= contact_icon($c['type']) ?></span>
                    <span class="contact-txt"><b><?= e($c['label']) ?></b><small><?= e($c['handle']) ?></small></span>
                </a>
                <?php endforeach; ?>
            </div>
            <span class="foot-note"><?= tr('contacts_note') ?></span>
        </div>
        <div class="foot-legal">
            <span class="foot-col-title"><?= te('docs_title') ?></span>
            <a href="/privacy"><?= te('privacy_link') ?></a>
            <a href="/offer"><?= te('offer_link') ?></a>
        </div>
    </div>
    <div class="wrap foot-bottom">
        <span>© <span id="year">2026</span> <?= e($brand) ?> · <?= te('foot_copy') ?></span>
        <span class="foot-spark">✦</span>
    </div>
</footer>

<?php if ($ny): ?>
<button class="ny-toggle" id="nyToggle" type="button" aria-pressed="true" title="<?= te('ny_btn_off') ?>">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
        <path d="M12 2v20M4 6l16 12M20 6L4 18M12 2l-2.5 2.5M12 2l2.5 2.5M12 22l-2.5-2.5M12 22l2.5-2.5M4 6l3.5.5M4 6l.5 3.5M20 18l-3.5-.5M20 18l-.5-3.5M20 6l-3.5.5M20 6l-.5 3.5M4 18l3.5-.5M4 18l.5-3.5"/>
        <line class="ny-slash" x1="3" y1="21" x2="21" y2="3"/>
    </svg>
    <span class="ny-toggle-label">Новый год</span>
</button>
<?php endif; ?>

<?php if ($works): ?>
<div class="work-modal" id="workModal" hidden>
    <div class="work-modal-back" data-work-close></div>
    <div class="work-modal-box" role="dialog" aria-modal="true" aria-labelledby="workModalTitle">
        <button class="work-modal-x" type="button" data-work-close aria-label="Закрыть">&times;</button>
        <div class="work-modal-media">
            <div class="work-modal-main">
                <img id="workModalImg" src="" alt="">
                <span class="wm-count" id="wmCount" aria-live="polite" hidden></span>
                <button class="wm-nav wm-prev" id="wmPrev" type="button" aria-label="Предыдущее фото" hidden>&#8249;</button>
                <button class="wm-nav wm-next" id="wmNext" type="button" aria-label="Следующее фото" hidden>&#8250;</button>
                <button class="wm-zoom" id="wmZoom" type="button" aria-label="Открыть фото в полном размере">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.6-3.6M11 8v6M8 11h6"/></svg>
                    Увеличить
                </button>
            </div>
            <div class="work-modal-thumbs" id="workModalThumbs" hidden></div>
        </div>
        <div class="work-modal-info">
            <span class="card-cat" id="workModalTag"></span>
            <h3 class="work-modal-title" id="workModalTitle"></h3>
            <p class="work-modal-desc" id="workModalDesc"></p>
            <div class="work-modal-actions">
                <a class="btn btn-primary" id="workModalLink" href="#" target="_blank" rel="noopener">Открыть сайт
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><path d="M15 3h6v6"/><path d="M10 14L21 3"/></svg>
                </a>
                <span class="work-modal-dead" id="workModalDead" hidden>Демосайт сейчас недоступен</span>
            </div>
        </div>
    </div>
</div>

<!-- Полноэкранный просмотр фотографий работы: стрелки, клавиатура, свайп -->
<div class="work-lightbox" id="workLightbox" hidden>
    <div class="work-lightbox-back" data-lb-close></div>
    <figure class="work-lightbox-fig" id="workLightboxStage">
        <img id="workLightboxImg" src="" alt="" draggable="false">
    </figure>
    <button class="work-lightbox-x" type="button" data-lb-close aria-label="Закрыть просмотр">&times;</button>
    <button class="work-lightbox-arrow work-lightbox-prev" id="workLightboxPrev" type="button" aria-label="Предыдущее фото" hidden>&#8249;</button>
    <button class="work-lightbox-arrow work-lightbox-next" id="workLightboxNext" type="button" aria-label="Следующее фото" hidden>&#8250;</button>
    <div class="work-lightbox-panel">
        <div class="work-lb-thumbs" id="workLightboxThumbs" hidden></div>
        <div class="work-lightbox-bar">
            <span class="work-lightbox-count" id="workLightboxCount" aria-live="polite" hidden></span>
            <span class="work-lightbox-title" id="workLightboxTitle"></span>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script>window.__AURA__ = <?= $dataJson ?>;</script>
<script src="/assets/js/main.min.js?v=<?= @filemtime(__DIR__ . '/assets/js/main.min.js') ?: 1 ?>" defer></script>
<?php livechat_widget(); ?>
<?php cookie_consent_html(); ?>
</body>
</html>
