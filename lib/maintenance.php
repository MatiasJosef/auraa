<?php
declare(strict_types=1);

/**
 * ============================================================
 *  AURA ✦ — режим технических работ
 * ============================================================
 *  Одна кнопка в админке закрывает сайт для посетителей.
 *  Разработчик (активная сессия админки) по-прежнему видит сайт.
 *
 *  Модуль подключается в самом конце lib/helpers.php, поэтому
 *  проверка выполняется на любой публичной странице сайта.
 * ============================================================
 */

/** Сайт закрыт на технические работы? */
function maintenance_enabled(): bool
{
    static $on = null;
    if ($on !== null) {
        return $on;
    }
    try {
        $on = setting('maintenance_on', '0') === '1';
    } catch (Throwable $e) {
        $on = false; // не ломаем сайт, если настройки недоступны
    }
    return $on;
}

/** Показывать закрытый сайт? Только разработчику / сотруднику с доступом. */
function maintenance_allowed(): bool
{
    if (PHP_SAPI === 'cli') {
        return true;
    }
    if (empty($_COOKIE['aura_admin'])) {
        return false;
    }
    try {
        admin_session();
    } catch (Throwable $e) {
        return true;
    }
    return !empty($_SESSION['admin']);
}

/** Проверка на входе в любую публичную страницу. */
function maintenance_gate(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    if (PHP_SAPI === 'cli' || !is_installed() || !maintenance_enabled()) {
        return;
    }

    // Служебные и авторизационные страницы остаются доступны.
    $script = strtolower((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($script !== '') {
        $public = ['/admin', '/maintenance.php', '/install.php', '/logout.php', '/reset.php', '/verify.php'];
        foreach ($public as $prefix) {
            if ($script === $prefix || str_starts_with($script, $prefix)) {
                return;
            }
        }
    }

    if (maintenance_allowed()) {
        return;
    }

    maintenance_render();
    exit;
}

/**
 * Заглушка «Технические работы»: 3D-частицы, анимации и служебный
 * вход для разработчика. Завершает выполнение скрипта.
 */
function maintenance_render(?string $error = null): void
{
    // Сессию открываем ДО первого вывода — иначе CSRF-токен не сохранится.
    try {
        admin_session();
    } catch (Throwable $e) {
        /* без сессии форма всё равно отобразится */
    }

    if (!headers_sent()) {
        http_response_code(503);
        header('Retry-After: 600');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }

    $brand   = 'aura•sites';
    $siteUrl = '';
    $vk      = '';
    $tg      = '';
    try {
        $brand   = (string)(cfg()['brand'] ?? 'aura•sites');
        $siteUrl = rtrim((string)(cfg()['site_url'] ?? ''), '/');
        $vk      = vk_url();
        $tg      = tg_url();
    } catch (Throwable $e) {
        /* значения по умолчанию выше */
    }

    $css = '/assets/css/maintenance.css?v=' . (@filemtime(__DIR__ . '/../assets/css/maintenance.css') ?: 1);
    $js  = '/assets/js/maintenance.js?v=' . (@filemtime(__DIR__ . '/../assets/js/maintenance.js') ?: 1);
    $alCss = '/assets/css/aura-loader.css?v=' . (@filemtime(__DIR__ . '/../assets/css/aura-loader.css') ?: 1);
    $alJs  = '/assets/js/aura-loader.js?v=' . (@filemtime(__DIR__ . '/../assets/js/aura-loader.js') ?: 1);
    ?>
<!DOCTYPE html>
<html lang="ru" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Технические работы — <?= e($brand) ?></title>
<meta name="description" content="Сайт временно закрыт на технические работы. Совсем скоро он вернётся — ещё лучше.">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#08080f">
<script>
/* Тех. работы: ВАУ-заставка проигрывается ВСЕГДА, даже при повторном заходе
   (sessionStorage не проверяем). Страница ждёт финала интро и затем «оживает». */
(function(){try{
  if(window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches)return;
  var h=document.documentElement;
  h.classList.add('aura-boot');
  setTimeout(function(){
    if(h.classList.contains('aura-boot')&&!h.classList.contains('aura-done')){
      h.classList.remove('aura-boot');
      var l=document.getElementById('auraLoader');if(l)l.remove();
      try{var ev;try{ev=new Event('aura:intro-done');}catch(e1){ev=document.createEvent('Event');ev.initEvent('aura:intro-done',true,true);}window.dispatchEvent(ev);}catch(e2){}
    }
  },9000);
}catch(e){}})();
</script>
<link rel="stylesheet" href="<?= e($alCss) ?>">
<?= icons_head() ?>
<link rel="preload" href="/assets/fonts/unbounded-cyrillic.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/assets/fonts/manrope-cyrillic.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/assets/fonts/fonts.css">
<link rel="stylesheet" href="<?= e($css) ?>">
</head>
<body class="mt">
<div id="auraLoader" aria-hidden="true">
    <div class="al-aurora"></div>
    <canvas id="alCanvas"></canvas>
    <div class="al-flash"></div>
    <div class="al-tag"><b>aura</b> · загрузка</div>
    <div class="al-skip"><span class="al-skip-more">нажмите, чтобы </span>пропустить</div>
    <div class="al-bottom">
        <div class="al-pct"><b>0</b><i>%</i></div>
        <div class="al-status">зажигаем ауру</div>
    </div>
    <div class="al-bar"><b></b></div>
</div>
<script src="<?= e($alJs) ?>" defer></script>
<div class="mt-bg" aria-hidden="true">
    <div class="mt-aurora mt-aurora--1"></div>
    <div class="mt-aurora mt-aurora--2"></div>
    <div class="mt-aurora mt-aurora--3"></div>
    <div class="mt-grid"></div>
    <canvas id="mtCanvas"></canvas>
    <div class="mt-noise"></div>
    <div class="mt-vignette"></div>
    <div class="mt-cursor" id="mtCursor"></div>
</div>

<header class="mt-top">
    <a class="mt-brand" href="/maintenance.php" aria-label="<?= e($brand) ?>">aura<b>•sites</b></a>
    <div class="mt-pill"><i></i> maintenance mode</div>
    <div class="mt-clock" id="mtClock">--:--:--</div>
</header>

<main class="mt-main">
    <div class="mt-emblem" id="mtEmblem" aria-hidden="true">
        <span class="mt-ring mt-ring--1"></span>
        <span class="mt-ring mt-ring--2"></span>
        <span class="mt-ring mt-ring--3"></span>
        <span class="mt-mark">✦</span>
    </div>

    <h1 class="mt-title">
        <span class="mt-line">Технические</span>
        <span class="mt-line mt-line--grad">работы</span>
    </h1>
    <p class="mt-sub">Мы приводим сайт в порядок и добавляем немного магии.<br>Совсем скоро всё вернётся — ещё лучше.</p>

    <div class="mt-console" role="status" aria-live="polite">
        <span class="mt-prompt">✦</span>
        <span class="mt-typing" id="mtTyping">поднимаем ауру</span><span class="mt-caret"></span>
    </div>

    <div class="mt-scan" aria-hidden="true"><i></i></div>

    <section class="mt-game" id="mtGame" aria-label="Мини-игра «Аура-раннер»">
        <div class="mt-game-head">
            <div class="mt-game-title">
                <span class="mt-game-badge">мини-игра</span>
                <b>Аура-раннер</b>
            </div>
            <div class="mt-game-stats">
                <div class="mt-game-stat"><span>счёт</span><b id="mtGameScore">0</b></div>
                <div class="mt-game-stat mt-game-stat--best"><span>рекорд</span><b id="mtGameBest">0</b></div>
            </div>
        </div>
        <div class="mt-game-stage">
            <canvas id="mtGameCanvas" tabindex="0" role="application" aria-label="Мини-игра «Аура-раннер»: перепрыгивайте осколки и собирайте искры. Пробел, клик или тап — прыжок, удерживайте — выше."></canvas>
        </div>
        <div class="mt-game-foot">
            <span class="mt-game-hint">пробел / клик / тап — прыжок · удерживай — выше</span>
            <button class="mt-game-restart" id="mtGameRestart" type="button">
                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
                заново
            </button>
        </div>
    </section>

</main>

<footer class="mt-foot">
    <div class="mt-foot-side">
        <?php if ($vk !== ''): ?><a href="<?= e($vk) ?>" target="_blank" rel="noopener">ВКонтакте</a><?php endif; ?>
        <?php if ($tg !== ''): ?><a href="<?= e($tg) ?>" target="_blank" rel="noopener">Telegram</a><?php endif; ?>
    </div>
    <div class="mt-foot-mid"><span>✦</span> сайт скоро вернётся</div>
    <div class="mt-foot-side mt-foot-right">
        <button class="mt-auth-btn" id="mtAuthBtn" type="button" aria-label="Служебный вход" title="Служебный вход">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="7.6" cy="15.4" r="3.4"/><path d="M10 13L20 3M15.2 3H21v5.8"/></svg>
        </button>
        <span>вы с нами <b id="mtTimer">00:00</b></span>
    </div>
</footer>

<div class="mt-modal" id="mtModal" aria-hidden="true">
    <div class="mt-modal-backdrop" data-mt-close></div>
    <div class="mt-modal-card" role="dialog" aria-modal="true" aria-labelledby="mtAuthTitle">
        <button class="mt-modal-close" type="button" data-mt-close aria-label="Закрыть">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
        <div class="mt-modal-head">
            <span class="mt-key" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="7.6" cy="15.4" r="3.4"/><path d="M10 13L20 3M15.2 3H21v5.8"/></svg>
            </span>
            <div>
                <h2 id="mtAuthTitle">Служебный вход</h2>
                <p>для разработчика и команды</p>
            </div>
        </div>
        <form method="post" action="/maintenance.php" class="mt-form mt-form--auth" id="mtForm" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e((string)($_GET['next'] ?? '')) ?>">
            <label class="mt-field">
                <span>Email</span>
                <input type="email" name="email" placeholder="dev@aura.ru" autocomplete="username" spellcheck="false" required>
            </label>
            <label class="mt-field">
                <span>Пароль</span>
                <input type="password" name="password" placeholder="••••••••" autocomplete="current-password" required>
            </label>
            <button class="mt-submit" type="submit">
                <span>Войти</span>
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </button>
        </form>
        <?php if ($error !== null && $error !== ''): ?>
        <div class="mt-alert" role="alert"><?= e($error) ?></div>
        <?php endif; ?>
    </div>
</div>

<script src="<?= e($js) ?>" defer></script>
</body>
</html>
    <?php
    exit;
}
