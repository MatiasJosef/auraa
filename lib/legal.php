<?php
declare(strict_types=1);
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/account.php';
require_once __DIR__ . '/livechat.php';

/**
 * Шапка и подвал юридических страниц (privacy.php, offer.php).
 * Оформление общее с витриной: те же контакты, тема, шапка и подвал.
 */
function legal_header(string $title, string $desc, string $slug): void
{
    if (!is_installed()) redirect('/install.php');

    acc_boot();
    acc_user(); // стартуем сессию до вывода HTML, чтобы в подвале знать, вошёл ли пользователь

    $brand    = cfg()['brand'];
    $siteUrl  = rtrim(cfg()['site_url'], '/');
    $contacts = contacts();
    $salesOpen = sales_open();
    $pauseMsg  = pause_message();
    $user      = acc_user();
    $ny        = ny_enabled();
    $bodyClass = trim(($salesOpen ? '' : 'has-pause') . ' ' . ($ny ? 'ny' : ''));
    ?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" id="themeColor" content="#08080f">
<meta name="color-scheme" content="dark light">
<title><?= e($brand) ?> — <?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<meta name="robots" content="index,follow">
<link rel="canonical" href="<?= e($siteUrl) ?>/<?= e($slug) ?>">
<?= icons_head() ?>
<?= font_preload() ?>
<script>
(function(){try{var t=localStorage.getItem('aura_theme');if(t!=='light'&&t!=='dark'){t=window.matchMedia&&matchMedia('(prefers-color-scheme: light)').matches?'light':'dark';}document.documentElement.setAttribute('data-theme',t);}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();
</script>
<link rel="stylesheet" href="/assets/fonts/fonts.css">
<link rel="stylesheet" href="/assets/css/style.min.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/style.min.css') ?: 1 ?>">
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
        <a class="logo" href="/#top" aria-label="<?= e($brand) ?> — на главную">
            <svg class="logo-mark" viewBox="0 0 32 32" width="26" height="26" aria-hidden="true">
                <defs><linearGradient id="lgLegal" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#8b5cf6"/><stop offset="1" stop-color="#22d3ee"/></linearGradient></defs>
                <path fill="url(#lgLegal)" d="M16 2c1.2 6.8 3.4 9.6 10.6 11.4v5.2C19.4 20.4 17.2 23.2 16 30c-1.2-6.8-3.4-9.6-10.6-11.4v-5.2C12.6 11.6 14.8 8.8 16 2z"/>
            </svg>
            <span class="logo-text">aura<b>•sites</b></span>
        </a>
        <nav class="head-nav" aria-label="Разделы">
            <a href="/demos/"><?= te('nav_catalog') ?></a>
            <a href="/#process"><?= te('nav_process') ?></a>
            <a href="/#custom"><?= te('nav_custom') ?></a>
            <a href="/#faq"><?= te('nav_faq') ?></a>
            <a href="/#connect"><?= te('nav_connect') ?></a>
        </nav>
        <div class="head-actions">
            <?php if (vk_group_url() !== ''): ?>
            <a class="head-ico" href="<?= e(vk_group_url()) ?>" target="_blank" rel="noopener" title="<?= te('vk_group_label') ?>" aria-label="<?= te('vk_group_label') ?>">
                <?= contact_icon('vk') ?>
            </a>
            <?php endif; ?>
            <?php if (tg_url() !== ''): ?>
            <a class="head-ico" href="<?= e(tg_url()) ?>" target="_blank" rel="noopener" title="<?= te('tg_label') ?>" aria-label="<?= te('tg_label') ?>">
                <?= contact_icon('tg') ?>
            </a>
            <?php endif; ?>
            <a class="btn btn-ghost btn-sm head-vk" href="<?= e(vk_url()) ?>" target="_blank" rel="noopener">
                <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" aria-hidden="true"><path d="M12.8 17.2c-5.4 0-8.6-3.8-8.7-10h2.7c.1 4.6 2.2 6.5 3.8 6.9V7.2h2.6v3.9c1.6-.2 3.3-2 3.9-3.9h2.6c-.4 2.3-2.1 4.1-3.3 4.9 1.2.6 3.1 2.2 3.9 5.1h-2.9c-.6-1.9-2.1-3.4-4.2-3.6v3.6h-.4z"/></svg>
                <?= te('head_vk_btn') ?>
            </a>
            <?php if ($user): ?>
            <a class="acc-user-pill" href="/account" title="Личный кабинет">
                <span class="acc-user-ava"><?= e(acc_initials((string)$user['name'], (string)$user['email'])) ?></span>
                <span class="acc-user-name"><?= e((string)$user['name'] !== '' ? (string)$user['name'] : 'Кабинет') ?></span>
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
        <a href="/#custom"><?= te('nav_custom') ?></a>
        <a href="/#faq"><?= te('nav_faq') ?></a>
        <a href="/#connect"><?= te('nav_connect') ?></a>
        <?php if ($user): ?>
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

<main id="main" class="legal-main">
<?php
}

function legal_footer(): void
{
    $brand    = cfg()['brand'];
    $siteUrl  = rtrim(cfg()['site_url'], '/');
    $contacts = contacts();
    $user      = acc_user();
    $ny        = ny_enabled();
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
            <a href="/#custom"><?= te('nav_custom') ?></a>
            <a href="/#faq"><?= te('nav_faq') ?></a>
            <a href="/#connect"><?= te('nav_connect') ?></a>
            <a href="<?= $user ? '/account' : '/login' ?>"><?= $user ? 'Личный кабинет' : 'Войти в кабинет' ?></a>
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
        <span>© <span id="year"><?= date('Y') ?></span> <?= e($brand) ?> · <?= te('foot_copy') ?></span>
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
<script>window.__AURA__ = <?= json_encode(['products' => [], 'salesOpen' => sales_open(), 'vk' => vk_url(), 'pauseMsg' => pause_message(), 'siteUrl' => rtrim(cfg()['site_url'], '/'), 'ny' => $ny, 'txt' => texts_for_js()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="/assets/js/main.min.js?v=<?= @filemtime(dirname(__DIR__) . '/assets/js/main.min.js') ?: 1 ?>" defer></script>
<?php livechat_widget(); ?>
</body>
</html>
    <?php
}