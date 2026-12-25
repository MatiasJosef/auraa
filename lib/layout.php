<?php
declare(strict_types=1);

/**
 * Общая «обёртка» страниц каталога (/demos и /shablon-…):
 * та же шапка, футер, темы, новогодний режим, Метрика и блок контактов,
 * что и на главной. Разметка повторяет index.php один в один.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/reviews.php';
require_once __DIR__ . '/works.php';
require_once __DIR__ . '/account.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/livechat.php';

function aura_boot(): array
{
    if (!is_installed()) redirect('/install.php');
    catalog_pages_schema();
    $v = [
        'products'  => active_products(),
        'salesOpen' => sales_open(),
        'vk'        => vk_url(),
        'vkGroup'   => vk_group_url(),
        'tg'        => tg_url(),
        'contacts'  => contacts(),
        'pauseMsg'  => pause_message(),
        'ny'        => ny_enabled(),
        'hasWorks'  => (bool)works_active(),
        'hasReviews'=> (bool)reviews_active(),
        'brand'     => cfg()['brand'],
        'siteUrl'   => rtrim(cfg()['site_url'], '/'),
        'accUser'   => null,
    ];
    try { acc_boot(); $v['accUser'] = acc_user(); } catch (Throwable $e) { error_log('[aura-acc] ' . $e->getMessage()); }
    return $v;
}

function aura_top(array $v, array $o): void
{
    $title = $o['title']; $desc = $o['desc'];
    $path  = $o['path'];
    $ogImg = $o['ogimg'] ?? ($v['siteUrl'] . '/assets/img/og.jpg');
    $active = $o['active'] ?? '';
    $bodyClass = trim(($v['salesOpen'] ? '' : 'has-pause') . ' ' . ($v['ny'] ? 'ny' : ''));
    extract($v, EXTR_SKIP);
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
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<?php if (!empty($o['noindex'])): ?><meta name="robots" content="noindex,follow">
<?php endif; ?>
<link rel="canonical" href="<?= e($siteUrl . $path) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:image" content="<?= e($ogImg) ?>">
<meta property="og:url" content="<?= e($siteUrl . $path) ?>">
<?= icons_head() ?>
<?= font_preload() ?>
<link rel="stylesheet" href="/assets/fonts/fonts.css">
<link rel="stylesheet" href="/assets/css/style.min.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/style.min.css') ?: 1 ?>">
<link rel="stylesheet" href="/assets/css/catalog.min.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/catalog.min.css') ?: 1 ?>">
<link rel="stylesheet" href="/assets/css/aura-check.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/aura-check.css') ?: 1 ?>">
<?php metrika_snippet(); ?>
</head>
<body class="<?= e($bodyClass) ?>">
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
        <a class="logo" href="/" aria-label="<?= e($brand) ?> — на главную">
            <svg class="logo-mark" viewBox="0 0 32 32" width="26" height="26" aria-hidden="true">
                <defs><linearGradient id="lg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#8b5cf6"/><stop offset="1" stop-color="#22d3ee"/></linearGradient></defs>
                <path fill="url(#lg)" d="M16 2c1.2 6.8 3.4 9.6 10.6 11.4v5.2C19.4 20.4 17.2 23.2 16 30c-1.2-6.8-3.4-9.6-10.6-11.4v-5.2C12.6 11.6 14.8 8.8 16 2z"/>
            </svg>
            <span class="logo-text">aura<b>•sites</b></span>
        </a>
        <nav class="head-nav" aria-label="Разделы">
            <a href="/demos/"<?= $active === 'demos' ? ' aria-current="page"' : '' ?>><?= te('nav_catalog') ?></a>
            <a href="/#process"><?= te('nav_process') ?></a>
            <?php if ($hasWorks): ?><a href="/#works">Наши работы</a><?php endif; ?>
            <?php if ($hasReviews): ?><a href="/#reviews"><?= te('nav_reviews') ?></a><?php endif; ?>
            <a href="/#custom"><?= te('nav_custom') ?></a>
            <a href="/#faq"><?= te('nav_faq') ?></a>
            <a href="#connect"><?= te('nav_connect') ?></a>
        </nav>
        <div class="head-actions">
            <?php if ($vkGroup !== ''): ?>
            <a class="head-ico" href="<?= e($vkGroup) ?>" target="_blank" rel="noopener" title="<?= te('vk_group_label') ?>" aria-label="<?= te('vk_group_label') ?>">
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
        <a href="/#process"><?= te('nav_process') ?></a>
        <?php if ($hasWorks): ?><a href="/#works">Наши работы</a><?php endif; ?>
        <?php if ($hasReviews): ?><a href="/#reviews"><?= te('nav_reviews') ?></a><?php endif; ?>
        <a href="/#custom"><?= te('nav_custom') ?></a>
        <a href="/#faq"><?= te('nav_faq') ?></a>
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
}

/** Блок контактов — копия секции connect с главной */
function aura_connect(array $v, array $opts = []): void
{
    extract($v, EXTR_SKIP);
    $mail = seller_email();
?>
<section class="connect" id="connect">
    <div class="wrap">
        <div class="connect-box reveal">
            <?php if ($ny): ?>
            <svg class="ny-drift" viewBox="0 0 1200 24" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0H1200V8C1100 14 1020 6 920 10S760 16 660 11S500 4 400 9S240 16 140 11S60 6 0 10Z" fill="rgba(238,247,255,.97)"/></svg>
            <?php endif; ?>
            <div class="cta-glow" aria-hidden="true"></div>
            <div class="sec-head center">
                <?php if (!empty($opts['cta'])): ?>
                <span class="kicker">✦ следующий шаг</span>
                <h2>Понравился готовый вариант<br>или хотите что-то своё?</h2>
                <p>Готовый сайт адаптирую под ваш бренд за 1–3 рабочих дня: тексты, фото, контакты. А если нужна уникальная идея — соберу сайт с нуля под вашу задачу. Напишите пару слов — отвечу лично и сориентирую по цене и срокам.</p>
                <?php else: ?>
                <span class="kicker"><?= te('connect_kicker') ?></span>
                <h2><?= te('connect_title') ?></h2>
                <p><?= te('connect_sub') ?></p>
                <?php endif; ?>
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
<?php
}

function aura_bottom(array $v, string $scripts = ''): void
{
    extract($v, EXTR_SKIP);
    $productsJson = [];
    foreach ($products as $p) {
        $productsJson[] = [
            'id' => (int)$p['id'], 'title' => $p['title'], 'category' => $p['category'],
            'badge' => $p['badge'], 'short' => $p['short_desc'], 'desc' => (string)$p['description'],
            'features' => array_values(array_filter(array_map('trim', explode("\n", (string)$p['features'])))),
            'price' => (int)$p['price'], 'priceFmt' => money((int)$p['price']),
            'oldFmt' => !empty($p['old_price']) ? money((int)$p['old_price']) : '',
            'pct' => discount_pct($p), 'demo' => $p['demo_url'], 'image' => image_url($p['image']),
        ];
    }
    $dataJson = json_encode([
        'products' => $productsJson, 'salesOpen' => $salesOpen, 'vk' => $vk,
        'pauseMsg' => $pauseMsg, 'siteUrl' => $siteUrl, 'ny' => $ny, 'txt' => texts_for_js(),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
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
            <a href="/#process"><?= te('nav_process') ?></a>
            <?php if ($hasWorks): ?><a href="/#works">Наши работы</a><?php endif; ?>
            <?php if ($hasReviews): ?><a href="/#reviews"><?= te('nav_reviews') ?></a><?php endif; ?>
            <a href="/#custom"><?= te('nav_custom') ?></a>
            <a href="/#faq"><?= te('nav_faq') ?></a>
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

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script>window.__AURA__ = <?= $dataJson ?>;</script>
<script src="/assets/js/main.min.js?v=<?= @filemtime(dirname(__DIR__) . '/assets/js/main.min.js') ?: 1 ?>" defer></script>
<?= $scripts ?>
<?php livechat_widget(); ?>
<?php cookie_consent_html(); ?>
</body>
</html>
<?php
}
