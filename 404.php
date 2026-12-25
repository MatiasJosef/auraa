<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/account.php';
require_once __DIR__ . '/lib/works.php';
require_once __DIR__ . '/lib/reviews.php';
require_once __DIR__ . '/lib/livechat.php';

http_response_code(404);

function err_cut(string $s, int $max): string
{
    if (preg_match('/^(.{' . $max . '})./us', $s, $m)) return $m[1] . '…';
    return $s;
}

$reqPath = (string)($_SERVER['REDIRECT_URL'] ?? $_SERVER['REQUEST_URI'] ?? '/');
$reqPath = (string)parse_url($reqPath, PHP_URL_PATH);
if ($reqPath === '') $reqPath = '/';
$reqPath = '/' . ltrim($reqPath, '/');

$brand     = 'aura•sites';
$siteUrl   = '';
$salesOpen = true;
$pauseMsg  = 'Заказы временно не принимаются';
$vk        = 'https://vk.ru/alvaroh';
$vkGroup   = 'https://vk.ru/aurasites';
$tg        = 'https://t.me/aurasites';
$ny        = true;
$contacts  = [];
$T         = texts_defaults();
$accUser   = null;
$hasWorks  = false;
$hasReviews = false;

if (is_file(__DIR__ . '/config.php') && is_installed()) {
    try {
        $brand     = cfg()['brand'];
        $siteUrl   = rtrim(cfg()['site_url'], '/');
        $salesOpen = sales_open();
        $pauseMsg  = pause_message();
        $vk        = vk_url();
        $vkGroup   = vk_group_url();
        $tg        = tg_url();
        $ny        = ny_enabled();
        $contacts  = contacts();
        $T         = texts();
        try { acc_boot(); $accUser = acc_user(); } catch (Throwable $e) {}
        try { $hasWorks = (bool)works_active(); } catch (Throwable $e) {}
        try { $hasReviews = (bool)reviews_active(); } catch (Throwable $e) {}
    } catch (Throwable $ex) {
    }
}
if (!$contacts) {
    $contacts = [
        ['type' => 'vk', 'url' => 'https://vk.ru/alvaroh', 'label' => $T['vk_dm_label'], 'handle' => 'vk.ru/alvaroh'],
        ['type' => 'tg', 'url' => 'https://t.me/aurasites', 'label' => $T['tg_dm_label'], 'handle' => '@aurasites · ' . $T['tg_dm_note']],
        ['type' => 'tgch', 'url' => 'https://t.me/aurasite', 'label' => $T['tg_channel_label'], 'handle' => '@aurasite · ' . $T['tg_channel_note']],
        ['type' => 'vk', 'url' => 'https://vk.ru/aurasites', 'label' => $T['vk_group_label'], 'handle' => 'vk.ru/aurasites'],
    ];
}

$te = static fn(string $k): string => e($T[$k] ?? '');
$tr = static function (string $k) use ($T): string {
    $s = e($T[$k] ?? '');
    $s = preg_replace('/\[b\](.*?)\[\/b\]/su', '<b>$1</b>', $s) ?? $s;
    $s = preg_replace('/\[i\](.*?)\[\/i\]/su', '<i>$1</i>', $s) ?? $s;
    $s = preg_replace('/\[grad\](.*?)\[\/grad\]/su', '<span class="grad">$1</span>', $s) ?? $s;
    return str_replace('[br]', '<br>', $s);
};

$host = (string)parse_url($siteUrl, PHP_URL_HOST);
if ($host === '') $host = (string)($_SERVER['HTTP_HOST'] ?? 'up.aura-assistant.ru');
$barAddr   = err_cut($host . $reqPath, 42);
$pathShown = err_cut($reqPath, 46);

$bodyClass = trim('err-page' . ($salesOpen ? '' : ' has-pause') . ($ny ? ' ny' : ''));

$dataJson = json_encode([
    'products'  => [],
    'salesOpen' => $salesOpen,
    'vk'        => $vk,
    'pauseMsg'  => $pauseMsg,
    'siteUrl'   => $siteUrl,
    'ny'        => $ny,
    'txt'       => array_intersect_key($T, array_flip([
        'modal_buy', 'modal_buy_paused', 'toast_copied', 'toast_nocopy',
        'toast_pause_cat', 'toast_pause_btn', 'msg_custom', 'msg_buy',
        'ny_toast_on', 'ny_toast_off', 'ny_btn_on', 'ny_btn_off',
        'theme_btn_light', 'theme_btn_dark',
    ])),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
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
<title><?= e($brand) ?> — страница не найдена (404)</title>
<meta name="description" content="Такой страницы нет. Вернитесь на главную или загляните в каталог готовых сайтов.">
<meta name="robots" content="noindex,follow">
<?= icons_head() ?>
<?= font_preload() ?>
<link rel="stylesheet" href="/assets/fonts/fonts.css">
<link rel="stylesheet" href="/assets/css/style.min.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.min.css') ?: 1 ?>">
<link rel="stylesheet" href="/assets/css/404.min.css?v=<?= @filemtime(__DIR__ . '/assets/css/404.min.css') ?: 1 ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<?php if ($ny): ?><script>try{if(localStorage.getItem('aura_ny')==='0')document.body.classList.remove('ny')}catch(e){}</script><?php endif; ?>

<?php if (!$salesOpen): ?>
<div class="pause-banner" role="status">
    <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><rect x="6" y="5" width="4" height="14" rx="1.5"/><rect x="14" y="5" width="4" height="14" rx="1.5"/></svg>
    <b><?= e($pauseMsg) ?></b>
    <span class="pause-sub"><?= $te('pause_sub') ?></span>
</div>
<?php endif; ?>

<header class="site-head" id="siteHead">
    <div class="wrap head-in">
        <a class="logo" href="/#top" aria-label="<?= e($brand) ?> — на главную">
            <svg class="logo-mark" viewBox="0 0 32 32" width="26" height="26" aria-hidden="true">
                <defs><linearGradient id="lg404" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#8b5cf6"/><stop offset="1" stop-color="#22d3ee"/></linearGradient></defs>
                <path fill="url(#lg404)" d="M16 2c1.2 6.8 3.4 9.6 10.6 11.4v5.2C19.4 20.4 17.2 23.2 16 30c-1.2-6.8-3.4-9.6-10.6-11.4v-5.2C12.6 11.6 14.8 8.8 16 2z"/>
            </svg>
            <span class="logo-text">aura<b>•sites</b></span>
        </a>
        <nav class="head-nav" aria-label="Разделы">
            <a href="/demos/"><?= $te('nav_catalog') ?></a>
            <a href="/#process"><?= $te('nav_process') ?></a>
            <?php if ($hasWorks): ?><a href="/#works">Наши работы</a><?php endif; ?>
            <?php if ($hasReviews): ?><a href="/#reviews"><?= $te('nav_reviews') ?></a><?php endif; ?>
            <a href="/#custom"><?= $te('nav_custom') ?></a>
            <a href="/#faq"><?= $te('nav_faq') ?></a>
            <a href="/#connect"><?= $te('nav_connect') ?></a>
        </nav>
        <div class="head-actions">
            <?php if ($vkGroup !== ''): ?>
            <a class="head-ico" href="<?= e($vkGroup) ?>" target="_blank" rel="noopener" title="<?= $te('vk_group_label') ?>" aria-label="<?= $te('vk_group_label') ?>">
                <?= contact_icon('vk') ?>
            </a>
            <?php endif; ?>
            <?php if ($tg !== ''): ?>
            <a class="head-ico" href="<?= e($tg) ?>" target="_blank" rel="noopener" title="<?= $te('tg_label') ?>" aria-label="<?= $te('tg_label') ?>">
                <?= contact_icon('tg') ?>
            </a>
            <?php endif; ?>
            <a class="btn btn-ghost btn-sm head-vk" href="<?= e($vk) ?>" target="_blank" rel="noopener">
                <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" aria-hidden="true"><path d="M12.8 17.2c-5.4 0-8.6-3.8-8.7-10h2.7c.1 4.6 2.2 6.5 3.8 6.9V7.2h2.6v3.9c1.6-.2 3.3-2 3.9-3.9h2.6c-.4 2.3-2.1 4.1-3.3 4.9 1.2.6 3.1 2.2 3.9 5.1h-2.9c-.6-1.9-2.1-3.4-4.2-3.6v3.6h-.4z"/></svg>
                <?= $te('head_vk_btn') ?>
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
            <button class="theme-toggle" id="themeToggle" type="button" aria-label="<?= $te('theme_btn_light') ?>" title="<?= $te('theme_btn_light') ?>" aria-pressed="false">
                <svg class="ico-sun" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4.1"/><path d="M12 2.6v2.1M12 19.3v2.1M4.6 4.6l1.5 1.5M17.9 17.9l1.5 1.5M2.6 12h2.1M19.3 12h2.1M4.6 19.4l1.5-1.5M17.9 6.1l1.5-1.5"/></svg>
                <svg class="ico-moon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 14.2A8.4 8.4 0 0 1 9.8 3.5 8.5 8.5 0 1 0 20.5 14.2z"/></svg>
            </button>
            <button class="burger" id="burger" aria-label="Меню" aria-expanded="false"><span></span><span></span></button>
        </div>
    </div>
    <nav class="mobile-nav" id="mobileNav" aria-label="Мобильное меню">
        <a href="/demos/"><?= $te('nav_catalog') ?></a>
        <a href="/#process"><?= $te('nav_process') ?></a>
        <?php if ($hasWorks): ?><a href="/#works">Наши работы</a><?php endif; ?>
        <?php if ($hasReviews): ?><a href="/#reviews"><?= $te('nav_reviews') ?></a><?php endif; ?>
        <a href="/#custom"><?= $te('nav_custom') ?></a>
        <a href="/#faq"><?= $te('nav_faq') ?></a>
            <a href="/#connect"><?= $te('nav_connect') ?></a>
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

<main id="main" class="err-main">
    <section class="hero err-hero">
        <div class="hero-bg" aria-hidden="true">
            <div class="blob b1"></div>
            <div class="blob b2"></div>
            <div class="blob b3"></div>
            <div class="grid-overlay"></div>
        </div>
        <div class="wrap hero-grid err-grid">
            <div class="err-copy">
                <?php if ($ny): ?>
                <div class="err-pills reveal">
                    <div class="ny-ribbon"><span aria-hidden="true">🎄</span>С наступающим Новым годом<i aria-hidden="true">✦</i></div>
                </div>
                <?php endif; ?>
                <span class="kicker reveal" style="--d:.04s">ошибка 404</span>
                <div class="err-code reveal" style="--d:.08s" aria-hidden="true"><span class="grad">404</span><span class="spark">✦</span></div>
                <h1 class="err-title reveal" style="--d:.14s">
                    <span class="err-plain">Такой страницы нет</span>
                    <span class="err-ny">Страница затерялась в сугробах</span>
                </h1>
                <p class="err-sub reveal" style="--d:.2s">
                    <span class="err-plain">Возможно, страницу перенесли, удалили или в адресе опечатка. Все готовые работы по-прежнему в каталоге.</span>
                    <span class="err-ny">Возможно, её замело, перенесли или в адресе опечатка. Каталогу снег не страшен — все работы на месте.</span>
                </p>
                <div class="err-cta reveal" style="--d:.26s">
                    <a class="btn btn-primary btn-lg" href="/">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5m0 0l6 6m-6-6l6-6"/></svg>
                        На главную
                    </a>
                    <a class="btn btn-outline btn-lg" href="/demos/">
                        Смотреть каталог
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14m0 0l-6-6m6 6l6-6"/></svg>
                    </a>
                </div>
                <p class="err-hint reveal" style="--d:.32s">Ссылка должна была работать? <a href="<?= e($vk) ?>" target="_blank" rel="noopener">Напишите мне</a> — починю ✦</p>
            </div>
            <div class="hero-visual err-visual reveal" style="--d:.2s" aria-hidden="true">
                <div class="err-card-wrap">
                    <div class="browser-card err-card" style="--rot:-2deg;--t:8s">
                        <?php if ($ny): ?>
                        <svg class="ny-drift" viewBox="0 0 1200 24" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0H1200V8C1100 14 1020 6 920 10S760 16 660 11S500 4 400 9S240 16 140 11S60 6 0 10Z" fill="rgba(238,247,255,.97)"/></svg>
                        <?php endif; ?>
                        <div class="bc-bar"><i></i><i></i><i></i><span><?= e($barAddr) ?></span></div>
                        <div class="err-card-body">
                            <div class="err-ico err-ny">
                                <svg viewBox="0 0 24 24" width="46" height="46" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M12 2v20M4 6l16 12M20 6L4 18M12 2l-2.5 2.5M12 2l2.5 2.5M12 22l-2.5-2.5M12 22l2.5-2.5M4 6l3.5.5M4 6l.5 3.5M20 18l-3.5-.5M20 18l-.5-3.5M20 6l-3.5.5M20 6l-.5 3.5M4 18l3.5-.5M4 18l.5-3.5"/></svg>
                            </div>
                            <div class="err-ico err-plain">
                                <svg viewBox="0 0 32 32" width="44" height="44"><defs><linearGradient id="lgErr" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#8b5cf6"/><stop offset="1" stop-color="#22d3ee"/></linearGradient></defs><path fill="url(#lgErr)" d="M16 2c1.2 6.8 3.4 9.6 10.6 11.4v5.2C19.4 20.4 17.2 23.2 16 30c-1.2-6.8-3.4-9.6-10.6-11.4v-5.2C12.6 11.6 14.8 8.8 16 2z"/></svg>
                            </div>
                            <b class="err-card-label">страница не найдена</b>
                            <span class="err-path"><?= e($pathShown) ?></span>
                        </div>
                    </div>
                </div>
                <div class="float-chip err-fc1">✦ 404</div>
                <div class="float-chip err-fc2">✦ каталог открыт</div>
            </div>
        </div>
    </section>
</main>

<footer class="site-foot">
    <?php if ($ny): ?>
    <svg class="ny-drift foot" viewBox="0 0 1200 24" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0H1200V8C1100 14 1020 6 920 10S760 16 660 11S500 4 400 9S240 16 140 11S60 6 0 10Z" fill="rgba(238,247,255,.97)"/></svg>
    <?php endif; ?>
    <div class="wrap foot-grid">
        <div class="foot-brand">
            <span class="logo-text">aura<b>•sites</b></span>
            <p><?= $tr('foot_tagline') ?></p>
        </div>
        <nav class="foot-nav" aria-label="Подвал">
            <a href="/demos/"><?= $te('nav_catalog') ?></a>
            <a href="/#process"><?= $te('nav_process') ?></a>
            <a href="/#custom"><?= $te('nav_custom') ?></a>
            <a href="/#faq"><?= $te('nav_faq') ?></a>
            <a href="/#connect"><?= $te('nav_connect') ?></a>
        </nav>
        <div class="foot-contact">
            <span class="foot-col-title"><?= $te('foot_contacts_title') ?></span>
            <div class="contact-list">
                <?php foreach ($contacts as $c): ?>
                <a class="contact-item" data-type="<?= e($c['type']) ?>" href="<?= e($c['url']) ?>" target="_blank" rel="noopener">
                    <span class="contact-ico"><?= contact_icon($c['type']) ?></span>
                    <span class="contact-txt"><b><?= e($c['label']) ?></b><small><?= e($c['handle']) ?></small></span>
                </a>
                <?php endforeach; ?>
            </div>
            <span class="foot-note"><?= $tr('contacts_note') ?></span>
        </div>
        <div class="foot-legal">
            <span class="foot-col-title"><?= $te('docs_title') ?></span>
            <a href="/privacy"><?= $te('privacy_link') ?></a>
            <a href="/offer"><?= $te('offer_link') ?></a>
        </div>
    </div>
    <div class="wrap foot-bottom">
        <span>© <span id="year"><?= date('Y') ?></span> <?= e($brand) ?> · <?= $te('foot_copy') ?></span>
        <span class="foot-spark">✦</span>
    </div>
</footer>

<?php if ($ny): ?>
<button class="ny-toggle" id="nyToggle" type="button" aria-pressed="true" title="<?= $te('ny_btn_off') ?>">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
        <path d="M12 2v20M4 6l16 12M20 6L4 18M12 2l-2.5 2.5M12 2l2.5 2.5M12 22l-2.5-2.5M12 22l2.5-2.5M4 6l3.5.5M4 6l.5 3.5M20 18l-3.5-.5M20 18l-.5-3.5M20 6l-3.5.5M20 6l-.5 3.5M4 18l3.5-.5M4 18l.5-3.5"/>
        <line class="ny-slash" x1="3" y1="21" x2="21" y2="3"/>
    </svg>
    <span class="ny-toggle-label">Новый год</span>
</button>
<?php endif; ?>

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script>window.__AURA__ = <?= $dataJson ?>;</script>
<script src="/assets/js/main.min.js?v=<?= @filemtime(__DIR__ . '/assets/js/main.min.js') ?: 1 ?>" defer></script>
<?php livechat_widget(); ?>
</body>
</html>
