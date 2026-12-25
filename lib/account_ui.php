<?php
declare(strict_types=1);

/**
 * Оформление страниц личного кабинета.
 * Использует style.css сайта + account.css, поэтому тёмная и светлая
 * темы работают автоматически.
 */

require_once __DIR__ . '/account.php';
require_once __DIR__ . '/livechat.php';

function acc_icon(string $name, int $size = 18): string
{
    $map = [
        'user'       => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'login'      => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/>',
        'logout'     => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'bag'        => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
        'check'      => '<path d="M20 6 9 17l-5-5"/>',
        'shield'     => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'spark'      => '<path d="M12 2c.9 5.1 2.5 7.2 8 8.5-5.5 1.3-7.1 3.4-8 8.5-.9-5.1-2.5-7.2-8-8.5C9.5 9.2 11.1 7.1 12 2z"/>',
        'mail'       => '<rect x="2" y="4" width="20" height="16" rx="3"/><path d="M3 7l9 6 9-6"/>',
        'chat'       => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M8 9h8M8 13h5"/>',
        'calendar'   => '<rect x="3" y="4" width="18" height="18" rx="3"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'copy'       => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'arrow-left' => '<path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/>',
        'lock'       => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'gift'       => '<path d="M20 12v10H4V12"/><rect x="2" y="7" width="20" height="5" rx="1"/><path d="M12 22V7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/>',
        'settings'   => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-1.8-.3 1.6 1.6 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1A1.6 1.6 0 0 0 9 19.4a1.6 1.6 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.6 1.6 0 0 0 .3-1.8 1.6 1.6 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1A1.6 1.6 0 0 0 4.6 9a1.6 1.6 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.6 1.6 0 0 0 1.8.3H9a1.6 1.6 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.6 1.6 0 0 0 1 1.5 1.6 1.6 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.6 1.6 0 0 0-.3 1.8V9a1.6 1.6 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.6 1.6 0 0 0-1.5 1z"/>',
        'download'   => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5"/><path d="M12 15V3"/>',
        'external'   => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6"/><path d="M10 14 21 3"/>',
        'key'        => '<path d="M21 2l-2 2"/><path d="M15.5 8.5 21 3"/><path d="M18.5 5.5 21 8"/><circle cx="8" cy="16" r="5"/><path d="M11.5 12.5 15.5 8.5"/>',
        'edit'       => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
    ];

    $body = $map[$name] ?? $map['spark'];
    $fill = $name === 'spark' ? 'currentColor' : 'none';

    return '<svg viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="' . $fill
        . '" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . $body . '</svg>';
}

function acc_logo_mark(int $size = 26): string
{
    return '<svg class="logo-mark" viewBox="0 0 32 32" width="' . $size . '" height="' . $size . '" aria-hidden="true">'
        . '<defs><linearGradient id="accLg" x1="0" y1="0" x2="1" y2="1">'
        . '<stop offset="0" stop-color="#8b5cf6"/><stop offset="1" stop-color="#22d3ee"/></linearGradient></defs>'
        . '<path fill="url(#accLg)" d="M16 2c1.2 6.8 3.4 9.6 10.6 11.4v5.2C19.4 20.4 17.2 23.2 16 30'
        . 'c-1.2-6.8-3.4-9.6-10.6-11.4v-5.2C12.6 11.6 14.8 8.8 16 2z"/></svg>';
}

function acc_site_name_html(): string
{
    $name = (string)(cfg()['brand'] ?? 'aura•sites');
    if (str_contains($name, '•')) {
        [$a, $b] = explode('•', $name, 2);
        return acc_h($a) . '<b>•' . acc_h($b) . '</b>';
    }
    return acc_h($name);
}

/**
 * @param array{title?:string, desc?:string, active?:string, noindex?:bool, body_class?:string} $opts
 */
/**
 * Адрес для action форм. Если хостинг редиректит /file.php → /file (ЧПУ),
 * POST на .php теряет данные: 302 превращает POST в GET. Поэтому, когда
 * страница открыта без .php, формы тоже отправляем без .php.
 */
function acc_form_url(string $path): string
{
    $reqPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
    if ($reqPath !== '' && $reqPath !== '/' && !preg_match('/\.php$/', $reqPath)) {
        $path = preg_replace('/\.php$/', '', $path) ?? $path;
    }
    return $path;
}

function acc_page_start(array $opts = []): void
{
    // Сессия нужна для CSRF-токена формы: стартуем до любого вывода HTML.
    admin_session();
    $user     = acc_user();
    $canAdmin = $user !== null && acc_has_admin_access($user);
    $title    = (string)($opts['title'] ?? 'Личный кабинет');
    $site     = (string)(cfg()['brand'] ?? 'aura•sites');
    $active   = (string)($opts['active'] ?? '');
    $noindex  = array_key_exists('noindex', $opts) ? (bool)$opts['noindex'] : true;
    $ny       = ny_enabled();
    $bodyCls  = trim('acc-body ' . ($ny ? 'ny ' : '') . (string)($opts['body_class'] ?? ''));
    $full     = $title . ' — ' . $site;

    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    if ($noindex) {
        header('X-Robots-Tag: noindex, nofollow');
    }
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
<title><?= acc_h($full) ?></title>
<?php if ($noindex): ?><meta name="robots" content="noindex,nofollow"><?php endif; ?>
<?php if (!empty($opts['desc'])): ?><meta name="description" content="<?= acc_h((string)$opts['desc']) ?>"><?php endif; ?>
<?= icons_head() ?>
<?= font_preload() ?>
<link rel="stylesheet" href="/assets/fonts/fonts.css">
<link rel="stylesheet" href="/assets/css/style.min.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/style.min.css') ?: 1 ?>">
<link rel="stylesheet" href="/assets/css/account.min.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/account.min.css') ?: '1.3' ?>">
<link rel="stylesheet" href="/assets/css/chat.min.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/chat.min.css') ?: 1 ?>">
<link rel="stylesheet" href="/assets/css/aura-check.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/aura-check.css') ?: 1 ?>">
<?php foreach ((array)($opts['css'] ?? []) as $cssHref): ?>
<link rel="stylesheet" href="<?= acc_h((string)$cssHref) ?>">
<?php endforeach; ?>
<?php if ($ny): ?><link rel="stylesheet" href="/assets/css/ny.min.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/ny.min.css') ?: 1 ?>"><?php endif; ?>
</head>
<body class="<?= acc_h($bodyCls) ?>">
<?php if ($ny): ?><script>try{if(localStorage.getItem('aura_ny')==='0')document.body.classList.remove('ny')}catch(e){}</script><?php endif; ?>

<header class="site-head acc-head" id="accHead">
    <div class="wrap head-in">
        <a class="logo" href="/" aria-label="<?= acc_h($site) ?> — на главную">
            <?= acc_logo_mark() ?>
            <span class="logo-text"><?= acc_site_name_html() ?></span>
        </a>

        <nav class="head-nav acc-nav" aria-label="Разделы">
            <a href="/demos/">Каталог</a>
            <a href="/#custom">Под заказ</a>
            <?php if ($user): ?>
                <a href="/account" class="<?= $active === 'account' ? 'is-active' : '' ?>">Мои покупки</a>
                <a href="/account#chats" class="<?= $active === 'chats' ? 'is-active' : '' ?>">Чаты</a>
                <a href="/settings_lk" class="<?= $active === 'settings' ? 'is-active' : '' ?>">Настройки</a>
            <?php endif; ?>
            <?php if ($canAdmin): ?>
                <a href="/login?next=/admin/">Админ-панель</a>
            <?php endif; ?>
        </nav>

        <div class="head-actions">
            <?php if ($user): ?>
                <a class="acc-user-pill" href="/account" title="Личный кабинет">
                    <span class="acc-user-ava"><?= acc_avatar_inner($user) ?></span>
                    <span class="acc-user-name"><?= acc_h((string)$user['name']) ?></span>
                </a>
                <form method="post" action="<?= acc_h(acc_form_url('/logout.php')) ?>" class="acc-inline">
                    <?= acc_csrf_field() ?>
                    <button class="head-ico" type="submit" title="Выйти из аккаунта" aria-label="Выйти из аккаунта"><?= acc_icon('logout', 18) ?></button>
                </form>
            <?php else: ?>
                <a class="btn btn-ghost btn-sm acc-hide-sm" href="/register">Регистрация</a>
                <a class="btn btn-primary btn-sm" href="/login"><?= acc_icon('login', 16) ?> Войти</a>
            <?php endif; ?>

            <button class="theme-toggle" id="themeToggle" type="button" aria-label="Переключить тему" title="Переключить тему" aria-pressed="false">
                <svg class="ico-sun" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4.1"/><path d="M12 2.6v2.1M12 19.3v2.1M4.6 4.6l1.5 1.5M17.9 17.9l1.5 1.5M2.6 12h2.1M19.3 12h2.1M4.6 19.4l1.5-1.5M17.9 6.1l1.5-1.5"/></svg>
                <svg class="ico-moon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 14.2A8.4 8.4 0 0 1 9.8 3.5 8.5 8.5 0 1 0 20.5 14.2z"/></svg>
            </button>

            <button class="burger acc-burger" id="accBurger" type="button" aria-label="Меню" aria-expanded="false">
                <span></span><span></span>
            </button>
        </div>
    </div>

    <nav class="mobile-nav" id="accMobileNav" aria-label="Мобильное меню">
        <a href="/demos/">Каталог</a>
        <a href="/#custom">Под заказ</a>
        <?php if ($user): ?>
            <a href="/account">Мои покупки</a>
            <a href="/account#chats">Чаты</a>
            <a href="/settings_lk">Настройки</a>
            <?php if ($canAdmin): ?><a href="/login?next=/admin/">Админ-панель</a><?php endif; ?>
        <?php else: ?>
            <a href="/login">Войти</a>
            <a href="/register">Регистрация</a>
        <?php endif; ?>
    </nav>
</header>

<?php if ($ny): ?>
<div class="ny-garland" id="nyGarland" aria-hidden="true"></div>
<canvas class="ny-snow" id="nySnow" aria-hidden="true"></canvas>
<?php endif; ?>

<main class="acc-main" id="main">
<?php
}

function acc_page_end(): void
{
    $year = date('Y');
    $site = acc_h((string)(cfg()['brand'] ?? 'aura•sites'));
    $ny   = ny_enabled();
    ?>
</main>

<footer class="site-foot acc-foot">
    <?php if ($ny): ?>
    <svg class="ny-drift foot" viewBox="0 0 1200 24" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0H1200V8C1100 14 1020 6 920 10S760 16 660 11S500 4 400 9S240 16 140 11S60 6 0 10Z" fill="rgba(238,247,255,.97)"/></svg>
    <?php endif; ?>
    <div class="wrap acc-foot-in">
        <span>© <?= $year ?> <?= $site ?> · личный кабинет</span>
        <nav class="acc-foot-nav" aria-label="Подвал">
            <a href="/">Главная</a>
            <a href="/privacy">Политика конфиденциальности</a>
            <a href="/offer">Оферта</a>
            <?php if (acc_is_user()): ?><a href="/account">Мой кабинет</a><?php endif; ?>
        </nav>
    </div>
</footer>

<?php if ($ny): ?>
<button class="ny-toggle" id="nyToggle" type="button" aria-pressed="true" title="Выключить новогоднее оформление">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
        <path d="M12 2v20M4 6l16 12M20 6L4 18M12 2l-2.5 2.5M12 2l2.5 2.5M12 22l-2.5-2.5M12 22l2.5-2.5M4 6l3.5.5M4 6l.5 3.5M20 18l-3.5-.5M20 18l-.5-3.5M20 6l-3.5.5M20 6l-.5 3.5M4 18l3.5-.5M4 18l.5-3.5"/>
        <line class="ny-slash" x1="3" y1="21" x2="21" y2="3"/>
    </svg>
    <span class="ny-toggle-label">Новый год</span>
</button>
<?php endif; ?>

<script src="/assets/js/account.min.js?v=1.4" defer></script>
<?php if ($ny): ?><script src="/assets/js/ny.min.js?v=<?= @filemtime(dirname(__DIR__) . '/assets/js/ny.min.js') ?: 1 ?>" defer></script><?php endif; ?>
<?php livechat_widget(); ?>
</body>
</html>
<?php
}

/** @param array<int|string,string> $errors */
function acc_alerts(array $errors = []): void
{
    foreach (acc_flashes() as $flash) {
        $type = in_array($flash['type'], ['ok', 'err', 'info'], true) ? $flash['type'] : 'info';
        $icon = $type === 'ok' ? 'check' : ($type === 'err' ? 'lock' : 'spark');
        echo '<div class="acc-alert acc-alert--' . $type . '" role="status">'
            . '<span class="acc-alert-ico">' . acc_icon($icon, 17) . '</span>'
            . '<span>' . acc_h($flash['msg']) . '</span></div>';
    }

    if ($errors) {
        echo '<div class="acc-alert acc-alert--err" role="alert"><span class="acc-alert-ico">' . acc_icon('lock', 17) . '</span>'
            . '<span><ul class="acc-err-list">';
        foreach ($errors as $error) {
            echo '<li>' . acc_h($error) . '</li>';
        }
        echo '</ul></span></div>';
    }
}

function acc_maint(string $title, string $text, string $icon = 'lock'): void
{
    ?>
    <div class="acc-wrap acc-wrap--narrow">
        <div class="acc-card acc-card--center acc-card--maint">
            <div class="acc-maint-ico"><?= acc_icon($icon, 26) ?></div>
            <h1 class="acc-h1"><?= acc_h($title) ?></h1>
            <p class="acc-lead"><?= acc_h($text) ?></p>
            <div class="acc-actions acc-actions--center">
                <a class="btn btn-primary" href="/">На главную</a>
                <?php if (vk_url() !== ''): ?>
                    <a class="btn btn-ghost" href="<?= acc_h(vk_url()) ?>" target="_blank" rel="noopener">Написать мне</a>
                <?php endif; ?>
            </div>
        </div>
        <p class="acc-small acc-muted acc-center" style="margin-top:16px">
            Уже есть аккаунт? <a class="acc-link" href="/login">Войти</a>
        </p>
    </div>
    <?php
}

function acc_auth_side(string $kicker, string $title, string $text, array $benefits): void
{
    ?>
    <aside class="acc-auth-side">
        <span class="kicker"><?= acc_h($kicker) ?></span>
        <h1><?= $title /* безопасный HTML с <span class="grad"> */ ?></h1>
        <p><?= acc_h($text) ?></p>
        <ul class="acc-benefits">
            <?php foreach ($benefits as $b): ?>
                <li>
                    <span class="acc-b-ico"><?= acc_icon($b['icon'] ?? 'spark', 17) ?></span>
                    <span><b><?= acc_h($b['title']) ?></b><span><?= acc_h($b['text']) ?></span></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </aside>
    <?php
}