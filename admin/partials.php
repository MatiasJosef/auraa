<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib/helpers.php';
require_once dirname(__DIR__) . '/lib/business.php';
require_once dirname(__DIR__) . '/lib/reviews.php';
require_once dirname(__DIR__) . '/lib/works.php';
require_once dirname(__DIR__) . '/lib/account.php';
require_once dirname(__DIR__) . '/lib/contracts.php';
require_once dirname(__DIR__) . '/lib/chat.php';
require_once dirname(__DIR__) . '/lib/guard.php';
require_once dirname(__DIR__) . '/lib/dist.php';

if (!is_installed()) redirect('/install.php');

function admin_header(string $title, string $active): void
{
    // CSRF и авторизация админки — до первого вывода HTML.
    admin_session();
    $open = sales_open();
    $maintOn = maintenance_enabled();
    $count = (int)db()->query('SELECT COUNT(*) FROM products')->fetchColumn();
    biz_schema();
    ctr_schema();
    chat_schema();
    acc_boot();
    $accUsers = acc_users_count();
    $ordersActive = orders_active_count();
    $reviewsCount = count(reviews_all());
    $worksCount = count(works_all());
    $ctrCount = ctr_count();
    $chatUnread = 0;
    try { $chatUnread = chat_unread_staff_total(); } catch (Throwable $e) { /* таблицы ещё создаются */ }
    // AURA GUARD: при первом входе в админку после обновления автоматически
    // защищаем все демо-сайты (если ключей ещё нет и демо не зашифрованы).
    $guardBootOk = 0;
    try {
        if (guard_boot_needed()) {
            $guardRes = guard_protect_all();
            $guardBootOk = (int)$guardRes['ok'];
            set_setting('guard_boot_done', '1');
        }
    } catch (Throwable $e) {
        error_log('[aura-guard] boot: ' . $e->getMessage());
        set_setting('guard_boot_done', '1');
    }
    $flash = take_flash();
    if ($guardBootOk > 0 && !$flash) {
        $flash = ['msg' => '✦ AURA GUARD: все демо-сайты (' . $guardBootOk . ' шт.) автоматически защищены ключами. Подробности — в разделе «Защита демо».', 'type' => 'ok'];
    }
    $ny = ny_enabled();
    ?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — админка aura•sites</title>
<meta name="robots" content="noindex,nofollow">
<?= icons_head() ?>
<link rel="stylesheet" href="/assets/fonts/fonts.css">
<link rel="stylesheet" href="/admin/assets/admin.css?v=<?= @filemtime(__DIR__ . '/assets/admin.css') ?: 1 ?>">
<link rel="stylesheet" href="/assets/css/chat.min.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/chat.min.css') ?: 1 ?>">
<link rel="stylesheet" href="/assets/css/aura-check.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/aura-check.css') ?: 1 ?>">
<?php if ($ny): ?><link rel="stylesheet" href="/assets/css/ny.min.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/ny.min.css') ?: 1 ?>"><?php endif; ?>
</head>
<body class="adm<?= $ny ? ' ny' : '' ?>">
<?php if ($ny): ?><script>try{if(localStorage.getItem('aura_ny')==='0')document.body.classList.remove('ny')}catch(e){}</script><?php endif; ?>
<?php if ($ny): ?>
<div class="ny-garland" id="nyGarland" aria-hidden="true"></div>
<canvas class="ny-snow" id="nySnow" aria-hidden="true"></canvas>
<?php endif; ?>
<div class="adm-shell">
    <aside class="adm-side">
        <a class="adm-logo" href="<?= e(admin_landing_url()) ?>">aura<b>•sites</b><span>admin</span></a>
        <?php if (($admRole = admin_role_name()) !== null): ?>
        <div class="adm-role" title="Ваша роль в команде — разделы настраивает разработчик">✦ <?= e($admRole) ?></div>
        <?php endif; ?>
        <nav class="adm-nav">
            <?php if (admin_can('dash')): ?><a href="/admin/" class="<?= $active === 'dash' ? 'active' : '' ?>"><i>◧</i> Обзор</a><?php endif; ?>
            <?php if (admin_can('products')): ?><a href="/admin/products" class="<?= $active === 'products' ? 'active' : '' ?>"><i>▤</i> Товары <b><?= $count ?></b></a><?php endif; ?>
            <?php if (admin_can('downloads')): ?><a href="/admin/downloads" class="<?= $active === 'downloads' ? 'active' : '' ?>"><i>⤓</i> Выдача сайтов</a><?php endif; ?>
            <?php if (admin_can('orders')): ?><a href="/admin/orders" class="<?= $active === 'orders' ? 'active' : '' ?>"><i>✉</i> Заказы<?php if ($ordersActive): ?> <b><?= $ordersActive ?></b><?php endif; ?></a><?php endif; ?>
            <?php if (admin_can('chats')): ?><a href="/admin/chats" class="<?= $active === 'chats' ? 'active' : '' ?>"><i>◍</i> Чаты<?php if ($chatUnread): ?> <b><?= (int)$chatUnread ?></b><?php endif; ?></a><?php endif; ?>
            <?php if (admin_can('contracts')): ?><a href="/admin/contracts" class="<?= $active === 'contracts' ? 'active' : '' ?>"><i>§</i> Договора<?php if ($ctrCount): ?> <b><?= $ctrCount ?></b><?php endif; ?></a><?php endif; ?>
            <?php if (admin_can('users')): ?><a href="/admin/users" class="<?= in_array($active, ['users', 'purchases'], true) ? 'active' : '' ?>"><i>◉</i> Аккаунты <b><?= $accUsers ?></b></a><?php endif; ?>
            <?php if (admin_can('reviews')): ?><a href="/admin/reviews" class="<?= $active === 'reviews' ? 'active' : '' ?>"><i>★</i> Отзывы <b><?= $reviewsCount ?></b></a><?php endif; ?>
            <?php if (admin_can('works')): ?><a href="/admin/works" class="<?= $active === 'works' ? 'active' : '' ?>"><i>▣</i> Наши работы <b><?= $worksCount ?></b></a><?php endif; ?>
            <?php if (admin_can('guard')): ?><a href="/admin/guard" class="<?= $active === 'guard' ? 'active' : '' ?>"><i>⛨</i> Защита демо</a><?php endif; ?>
            <?php if (admin_can('stats')): ?><a href="/admin/stats" class="<?= $active === 'stats' ? 'active' : '' ?>"><i>◔</i> Статистика</a><?php endif; ?>
            <?php if (admin_can('texts')): ?><a href="/admin/texts" class="<?= $active === 'texts' ? 'active' : '' ?>"><i>✎</i> Тексты сайта</a><?php endif; ?>
            <?php if (admin_can('settings')): ?><a href="/admin/settings" class="<?= $active === 'settings' ? 'active' : '' ?>"><i>⚙</i> Настройки</a><?php endif; ?>
        </nav>
        <div class="adm-side-foot">
            <?php if (!empty($_SESSION['admin_via_acc'])): ?>
            <a class="back-acc" href="/account">← Вернуться в личный кабинет</a>
            <?php endif; ?>
            <a href="/" target="_blank" rel="noopener">Открыть сайт ↗</a>
            <a href="/admin/logout" class="logout">Выйти</a>
        </div>
    </aside>
    <div class="adm-backdrop" id="admBackdrop"></div>
    <div class="adm-main">
        <div class="adm-top">
            <button class="adm-burger" id="admBurger" type="button" aria-label="Меню" aria-expanded="false"><span></span><span></span><span></span></button>
            <h1><?= e($title) ?></h1>
            <?php if (admin_can('dash')): ?>
            <?php if ($maintOn): ?>
            <a class="sales-pill off maint-pill" href="/admin/" title="Сайт закрыт на технические работы — переключается на странице «Обзор»">
                <span class="dot"></span>Сайт закрыт
            </a>
            <?php else: ?>
            <a class="sales-pill <?= $open ? 'on' : 'off' ?>" href="/admin/" title="Переключается на странице «Обзор»">
                <span class="dot"></span><?= $open ? 'Заказы принимаются' : 'Продажи на паузе' ?>
            </a>
            <?php endif; ?>
            <?php else: ?>
            <?php if ($maintOn): ?>
            <span class="sales-pill off maint-pill"><span class="dot"></span>Сайт закрыт</span>
            <?php else: ?>
            <span class="sales-pill <?= $open ? 'on' : 'off' ?>">
                <span class="dot"></span><?= $open ? 'Заказы принимаются' : 'Продажи на паузе' ?>
            </span>
            <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php if ($flash): ?>
        <div class="flash <?= e($flash['type']) ?>" id="flash"><?= e($flash['msg']) ?></div>
        <?php endif; ?>
        <div class="adm-content">
    <?php
}

function admin_footer(): void
{
    $ny = ny_enabled();
    ?>
        </div>
        <footer class="adm-foot"><?php if ($ny): ?><svg class="ny-drift foot" viewBox="0 0 1200 24" preserveAspectRatio="none" aria-hidden="true"><path d="M0 0H1200V8C1100 14 1020 6 920 10S760 16 660 11S500 4 400 9S240 16 140 11S60 6 0 10Z" fill="rgba(238,247,255,.97)"/></svg><?php endif; ?>aura•sites · панель управления · <?= date('Y') ?></footer>
    </div>
</div>
<?php if ($ny): ?>
<button class="ny-toggle" id="nyToggle" type="button" aria-pressed="true" title="Выключить новогоднее оформление">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
        <path d="M12 2v20M4 6l16 12M20 6L4 18M12 2l-2.5 2.5M12 2l2.5 2.5M12 22l-2.5-2.5M12 22l2.5-2.5M4 6l3.5.5M4 6l.5 3.5M20 18l-3.5-.5M20 18l-.5-3.5M20 6l-3.5.5M20 6l-.5 3.5M4 18l3.5-.5M4 18l.5-3.5"/>
        <line class="ny-slash" x1="3" y1="21" x2="21" y2="3"/>
    </svg>
    <span class="ny-toggle-label">Новый год</span>
</button>
<?php endif; ?>
<script src="/admin/assets/admin.js?v=<?= @filemtime(__DIR__ . '/assets/admin.js') ?: 1 ?>" defer></script>
<?php if ($ny): ?><script src="/assets/js/ny.min.js?v=<?= @filemtime(dirname(__DIR__) . '/assets/js/ny.min.js') ?: 1 ?>" defer></script><?php endif; ?>
</body>
</html>
    <?php
}
